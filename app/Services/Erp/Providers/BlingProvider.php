<?php

namespace App\Services\Erp\Providers;

use App\Models\Order;
use App\Services\Erp\Contracts\ErpProvider;
use App\Services\Erp\Contracts\IssuesInvoices;
use App\Services\Erp\DTO\ErpProduct;
use App\Services\Erp\Exceptions\ErpException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Bling API v3 (OAuth2). Credenciais esperadas:
 * ['access_token' => ..., 'refresh_token' => ..., 'expires_at' => unix timestamp]
 *
 * Confira a documentação oficial (developer.bling.com.br) antes de ir para produção:
 * campos e limites de requisição podem mudar.
 */
class BlingProvider implements ErpProvider, IssuesInvoices
{
    public function __construct(private array $credentials) {}

    public function key(): string
    {
        return 'bling';
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('erp.bling.base_url'))
            ->withToken($this->credentials['access_token'] ?? '')
            ->acceptJson()
            ->timeout(30)
            ->retry(2, 500, throw: false);
    }

    public function fetchProducts(int $page): array
    {
        $response = $this->http()->get('/produtos', [
            'pagina' => $page,
            'limite' => 100,
            'criterio' => 2, // somente ativos
        ]);

        if ($response->failed()) {
            throw ErpException::requestFailed('bling', $response->status(), $response->body());
        }

        $rows = $response->json('data', []);
        if ($rows === []) {
            return [];
        }

        $stocks = $this->fetchStocks(array_column($rows, 'id'));

        return array_map(fn (array $p) => new ErpProduct(
            externalId: (string) $p['id'],
            title: $p['nome'],
            price: (float) ($p['preco'] ?? 0),
            stock: (int) ($stocks[$p['id']] ?? 0),
            sku: $p['codigo'] ?? null,
            active: ($p['situacao'] ?? 'A') === 'A',
        ), $rows);
    }

    /** @return array<int|string, float> idProduto => saldo */
    private function fetchStocks(array $ids): array
    {
        $response = $this->http()->get('/estoques/saldos', ['idsProdutos' => $ids]);

        if ($response->failed()) {
            throw ErpException::requestFailed('bling', $response->status(), $response->body());
        }

        $map = [];
        foreach ($response->json('data', []) as $row) {
            $map[$row['produto']['id']] = $row['saldoVirtualTotal'] ?? 0;
        }

        return $map;
    }

    public function updateStock(string $externalId, int $quantity): void
    {
        $response = $this->http()->post('/estoques', [
            'produto' => ['id' => (int) $externalId],
            'operacao' => 'B', // B = balanço (define saldo absoluto)
            'quantidade' => $quantity,
            'observacoes' => 'Atualizado por Lojas da Quebrada',
        ]);

        if ($response->failed()) {
            throw ErpException::requestFailed('bling', $response->status(), $response->body());
        }
    }

    public function pushOrder(Order $order): string
    {
        $order->loadMissing(['items.product', 'buyer']);

        $response = $this->http()->post('/pedidos/vendas', [
            'data' => $order->created_at->format('Y-m-d'),
            'numeroLoja' => (string) $order->id,
            'contato' => ['nome' => $order->buyer->name],
            'itens' => $order->items->map(fn ($i) => [
                'codigo' => $i->product->sku,
                'descricao' => $i->title,
                'quantidade' => $i->quantity,
                'valor' => (float) $i->unit_price,
            ])->all(),
            'transporte' => ['frete' => (float) $order->shipping_fee],
        ]);

        if ($response->failed()) {
            throw ErpException::requestFailed('bling', $response->status(), $response->body());
        }

        return (string) $response->json('data.id');
    }

    public function parseWebhook(array $payload): array
    {
        // Bling envia { "event": "stock.updated", "data": { "produto": { "id": ... } } } (formato v3)
        $event = $payload['event'] ?? '';
        $id = $payload['data']['produto']['id'] ?? $payload['data']['id'] ?? null;

        if (! $id) {
            return [];
        }

        $type = str_starts_with($event, 'stock') ? 'stock' : 'product';

        return [['type' => $type, 'external_id' => (string) $id]];
    }

    /**
     * Emissão de NF-e pelo Bling: gera a nota do pedido, transmite e lê os dados.
     * ATENÇÃO: endpoints e nomes de campos escritos a partir da documentação pública da API v3
     * (pedidos/vendas/{id}/gerar-nfe, nfe/{id}/enviar, nfe/{id}); validar numa conta de teste.
     */
    public function generateInvoice(string $externalOrderId): array
    {
        $generated = $this->http()->post("/pedidos/vendas/{$externalOrderId}/gerar-nfe");
        if ($generated->failed()) {
            throw ErpException::requestFailed('bling', $generated->status(), $generated->body());
        }

        $nfeId = $generated->json('data.idNotaFiscal') ?? $generated->json('data.id');
        if (! $nfeId) {
            throw new ErpException('[bling] a API não devolveu o id da nota fiscal gerada.');
        }

        $sent = $this->http()->post("/nfe/{$nfeId}/enviar");
        if ($sent->failed()) {
            throw ErpException::requestFailed('bling', $sent->status(), $sent->body());
        }

        $nfe = $this->http()->get("/nfe/{$nfeId}")->json('data', []);

        return [
            'number' => isset($nfe['numero']) ? (string) $nfe['numero'] : null,
            'series' => isset($nfe['serie']) ? (string) $nfe['serie'] : null,
            'access_key' => $nfe['chaveAcesso'] ?? null,
            'pdf_url' => $nfe['linkPDF'] ?? $nfe['linkDanfe'] ?? null,
            'xml_url' => $nfe['xml'] ?? null,
            'external_id' => (string) $nfeId,
        ];
    }

    public function refreshCredentials(): ?array
    {
        $expiresAt = $this->credentials['expires_at'] ?? 0;
        if ($expiresAt > time() + 300) {
            return null;
        }

        $response = Http::asForm()
            ->withBasicAuth(config('erp.bling.client_id'), config('erp.bling.client_secret'))
            ->post(config('erp.bling.oauth_url').'/token', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $this->credentials['refresh_token'] ?? '',
            ]);

        if ($response->failed()) {
            throw ErpException::requestFailed('bling', $response->status(), $response->body());
        }

        $this->credentials = [
            'access_token' => $response->json('access_token'),
            'refresh_token' => $response->json('refresh_token'),
            'expires_at' => time() + (int) $response->json('expires_in', 21600),
        ];

        return $this->credentials;
    }
}
