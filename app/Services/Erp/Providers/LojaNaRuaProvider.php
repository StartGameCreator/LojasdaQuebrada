<?php

namespace App\Services\Erp\Providers;

use App\Models\Order;
use App\Services\Erp\Contracts\CancelsOrders;
use App\Services\Erp\Contracts\ErpProvider;
use App\Services\Erp\Contracts\IssuesInvoices;
use App\Services\Erp\DTO\ErpProduct;
use App\Services\Erp\Exceptions\ErpException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * LojanaRua — ERP oficial do Lojas da Quebrada (API /api/v1/marketplace do ERP).
 * Credenciais (criadas automaticamente na ativação): ['token' => ..., 'tenant_id' => ...]
 *
 * O ERP é o dono de produtos, preços e estoque: o catálogo vem de lá; pedidos daqui viram
 * pedidos de venda lá (reservando estoque); cancelamentos liberam a reserva; a NF-e é emitida lá.
 */
class LojaNaRuaProvider implements CancelsOrders, ErpProvider, IssuesInvoices
{
    public const KEY = 'lojanarua';

    public function __construct(private array $credentials) {}

    public function key(): string
    {
        return self::KEY;
    }

    public static function baseUrl(): string
    {
        return rtrim((string) config('erp.lojanarua.base_url'), '/');
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(self::baseUrl().'/marketplace')
            ->withToken($this->credentials['token'] ?? '')
            ->acceptJson()
            ->timeout(30)
            ->retry(2, 500, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException, throw: false);
    }

    /** @return array<string, mixed> */
    private function data(Response $response): array
    {
        if ($response->failed()) {
            $message = $response->json('error.message') ?? mb_substr($response->body(), 0, 300);
            $details = collect((array) $response->json('error.details'))->flatten()->implode(' ');
            throw new ErpException(trim("[lojanarua] {$message} {$details}")." (HTTP {$response->status()})");
        }

        return (array) $response->json('data', []);
    }

    public function fetchProducts(int $page): array
    {
        $response = $this->http()->get('/products', ['page' => $page, 'per_page' => 100]);
        $rows = $this->data($response);
        if ($page > (int) $response->json('meta.pagination.last_page', 1)) {
            return [];
        }

        return array_map(fn (array $p) => new ErpProduct(
            externalId: (string) $p['id'],
            title: (string) $p['name'],
            price: round(((int) $p['price_cents']) / 100, 2),
            stock: (int) $p['stock'],
            sku: $p['code'] ?? null,
            description: $p['description'] ?? null,
            active: (bool) ($p['active'] ?? true),
        ), $rows);
    }

    public function updateStock(string $externalId, int $quantity): void
    {
        $this->data($this->http()->put("/products/{$externalId}/stock", ['quantity' => max(0, $quantity)]));
    }

    public function pushOrder(Order $order): string
    {
        $order->loadMissing(['items.product', 'buyer']);

        $items = $order->items->map(function ($item) use ($order) {
            $product = $item->product;
            if (! $product || $product->external_source !== self::KEY || ! $product->external_id) {
                throw new ErpException("[lojanarua] o produto \"{$item->title}\" do pedido #{$order->id} não veio do ERP: sincronize o catálogo e cadastre-o no ERP.");
            }

            return [
                'product_id' => $product->external_id,
                'quantity' => (int) $item->quantity,
                'unit_price_cents' => (int) round(((float) $item->unit_price) * 100),
            ];
        })->all();

        $address = (array) ($order->delivery_address ?? []);
        $pick = fn (string ...$keys) => ($v = collect($keys)->map(fn ($k) => $address[$k] ?? null)->first(fn ($v) => is_scalar($v) && $v !== '')) === null ? null : mb_substr((string) $v, 0, 150);

        $payload = [
            'external_id' => (string) $order->id,
            'customer' => array_filter([
                'name' => $order->buyer?->name ?? 'Cliente do marketplace',
                'email' => $order->buyer?->email,
                'phone' => $order->buyer?->phone,
                'address' => array_filter([
                    'street' => $pick('street', 'rua', 'logradouro', 'address'),
                    'number' => $pick('number', 'numero'),
                    'complement' => $pick('complement', 'complemento'),
                    'district' => $pick('district', 'neighborhood', 'bairro'),
                    'city' => $pick('city', 'cidade'),
                    'state' => $pick('state', 'uf', 'estado'),
                    'zip' => $pick('zip', 'cep'),
                ], fn ($v) => $v !== null),
            ], fn ($v) => $v !== null && $v !== []),
            'items' => $items,
            'discount_cents' => (int) round(((float) $order->discount) * 100),
            'shipping_cents' => (int) round(((float) $order->shipping_fee) * 100),
            'notes' => "Entrega: {$order->delivery_method->value} · Pagamento: {$order->payment_method}",
        ];

        $data = $this->data($this->http()->post('/orders', $payload));
        foreach ($data['warnings'] ?? [] as $warning) {
            Log::warning("[lojanarua] pedido #{$order->id}: {$warning}");
        }

        return (string) $data['id'];
    }

    public function cancelOrder(string $marketplaceOrderId): void
    {
        $response = $this->http()->post("/orders/{$marketplaceOrderId}/cancel");
        if ($response->status() === 404) {
            return; // nunca chegou ao ERP: nada a liberar
        }
        $this->data($response);
    }

    public function parseWebhook(array $payload): array
    {
        // O ERP avisa "catálogo mudou" (estoque, preço ou produto); a loja ressincroniza o catálogo.
        return ($payload['event'] ?? null) === 'catalog.changed' ? [['type' => 'stock', 'external_id' => '*']] : [];
    }

    /**
     * Fatura o pedido no ERP e emite a NF-e. A SEFAZ responde de forma assíncrona: consulta por até ~40 s.
     * O id recebido é o do pedido no ERP (ou o deste marketplace; o ERP aceita os dois).
     */
    public function generateInvoice(string $externalOrderId): array
    {
        $doc = $this->data($this->http()->timeout(90)->post("/orders/{$externalOrderId}/invoice"));

        for ($i = 0; $i < 8 && in_array($doc['status'] ?? null, ['signed', 'processing'], true); $i++) {
            sleep((int) config('erp.lojanarua.invoice_poll_seconds', 5));
            $doc = $this->data($this->http()->get("/orders/{$externalOrderId}/invoice"));
        }

        if (in_array($doc['status'] ?? null, ['rejected', 'denied'], true)) {
            throw new ErpException('[lojanarua] nota recusada pela SEFAZ: '.($doc['status_message'] ?? $doc['last_error'] ?? $doc['status']));
        }
        if (! in_array($doc['status'] ?? null, ['authorized', 'contingency'], true)) {
            throw new ErpException('[lojanarua] nota '.($doc['number'] ?? '').' ainda aguardando a SEFAZ ('.($doc['status_label'] ?? $doc['status'] ?? '?').'). Tente de novo em alguns minutos.');
        }

        $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', self::baseUrl());

        return [
            'number' => isset($doc['number']) ? (string) $doc['number'] : null,
            'series' => isset($doc['series']) ? (string) $doc['series'] : null,
            'access_key' => $doc['access_key'] ?? null,
            'pdf_url' => ! empty($doc['pdf_path']) ? $origin.$doc['pdf_path'] : null,
            'xml_url' => ! empty($doc['xml_path']) ? $origin.$doc['xml_path'] : null,
            'external_id' => isset($doc['id']) ? (string) $doc['id'] : null,
        ];
    }

    public function refreshCredentials(): ?array
    {
        return null; // token técnico sem expiração; reconectar gera outro e revoga o anterior
    }
}
