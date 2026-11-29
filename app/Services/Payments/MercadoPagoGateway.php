<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Exceptions\PaymentException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Mercado Pago (API de pagamentos v1 + Checkout Pro), usando o access token do PRÓPRIO lojista:
 * o dinheiro cai direto na conta dele. Conferir campos na documentação oficial
 * (mercadopago.com.br/developers) antes de produção.
 */
class MercadoPagoGateway implements PaymentGateway
{
    public function __construct(private string $accessToken) {}

    public function key(): string
    {
        return 'mercadopago';
    }

    private function http(?string $idempotencyKey = null): PendingRequest
    {
        $request = Http::baseUrl(config('payments.mercadopago.base_url'))
            ->withToken($this->accessToken)
            ->acceptJson()
            ->timeout(20);

        // Idempotência evita cobrança em dobro se a requisição for repetida.
        return $idempotencyKey ? $request->withHeaders(['X-Idempotency-Key' => $idempotencyKey]) : $request;
    }

    public function verifyCredentials(): array
    {
        $response = $this->http()->get('/users/me');

        if ($response->failed()) {
            throw PaymentException::requestFailed('mercadopago', $response->status(), $response->body());
        }

        return ['account_id' => $response->json('id'), 'nickname' => $response->json('nickname')];
    }

    public function createPix(Order $order, string $payerEmail, string $notificationUrl): Payment
    {
        $expires = now()->addMinutes(config('marketplace.payment_expiry_minutes'));

        $response = $this->http("pix-order-{$order->id}-".Str::uuid())->post('/v1/payments', [
            'transaction_amount' => (float) $order->total,
            'description' => "Pedido #{$order->id} — Lojas da Quebrada",
            'payment_method_id' => 'pix',
            'payer' => ['email' => $payerEmail],
            'external_reference' => (string) $order->id,
            'notification_url' => $notificationUrl,
            'date_of_expiration' => $expires->format('Y-m-d\TH:i:s.vP'),
        ]);

        if ($response->failed()) {
            throw PaymentException::requestFailed('mercadopago', $response->status(), $response->body());
        }

        $data = $response->json();
        $tx = $data['point_of_interaction']['transaction_data'] ?? [];

        return $order->payments()->create([
            'provider' => 'mercadopago',
            'method' => 'pix',
            'status' => $this->mapStatus($data['status'] ?? 'pending'),
            'external_id' => (string) $data['id'],
            'amount' => $order->total,
            'pix_copy_paste' => $tx['qr_code'] ?? null,
            'pix_qr_base64' => $tx['qr_code_base64'] ?? null,
            'expires_at' => $expires,
            'raw' => $data,
        ]);
    }

    public function createCheckout(Order $order, string $payerEmail, string $notificationUrl, string $backUrl): Payment
    {
        // O checkout mostra um único item com o total do pedido (já inclui frete e desconto de cupom);
        // o detalhamento dos itens fica no pedido de Lojas da Quebrada.
        $response = $this->http()->post('/checkout/preferences', [
            'items' => [[
                'title' => "Pedido #{$order->id} — Lojas da Quebrada",
                'quantity' => 1,
                'unit_price' => (float) $order->total, // já inclui frete e desconto
                'currency_id' => 'BRL',
            ]],
            'payer' => ['email' => $payerEmail],
            'external_reference' => (string) $order->id,
            'notification_url' => $notificationUrl,
            'back_urls' => ['success' => $backUrl, 'pending' => $backUrl, 'failure' => $backUrl],
            'auto_return' => 'approved',
            'payment_methods' => ['excluded_payment_types' => [['id' => 'ticket'], ['id' => 'atm']]], // cartão + Pix
            'expires' => true,
            'expiration_date_to' => now()->addMinutes(config('marketplace.payment_expiry_minutes'))->format('Y-m-d\TH:i:s.vP'),
        ]);

        if ($response->failed()) {
            throw PaymentException::requestFailed('mercadopago', $response->status(), $response->body());
        }

        $data = $response->json();

        return $order->payments()->create([
            'provider' => 'mercadopago',
            'method' => 'card',
            'status' => 'pending',
            'external_id' => null, // o id do pagamento só existe após o comprador pagar
            'amount' => $order->total,
            'checkout_url' => $data['init_point'] ?? null,
            'expires_at' => now()->addMinutes(config('marketplace.payment_expiry_minutes')),
            'raw' => ['preference_id' => $data['id'] ?? null],
        ]);
    }

    public function fetch(string $externalId): array
    {
        $response = $this->http()->get("/v1/payments/{$externalId}");

        if ($response->failed()) {
            throw PaymentException::requestFailed('mercadopago', $response->status(), $response->body());
        }

        $data = $response->json();

        return [
            'external_id' => (string) $data['id'],
            'status' => $this->mapStatus($data['status'] ?? 'pending'),
            'order_id' => isset($data['external_reference']) ? (int) $data['external_reference'] : null,
            'amount' => (float) ($data['transaction_amount'] ?? 0),
            'raw' => $data,
        ];
    }

    public function refund(Payment $payment): void
    {
        $response = $this->http("refund-{$payment->id}")->post("/v1/payments/{$payment->external_id}/refunds", []);

        if ($response->failed()) {
            throw PaymentException::requestFailed('mercadopago', $response->status(), $response->body());
        }
    }

    private function mapStatus(string $status): string
    {
        return match ($status) {
            'approved' => 'approved',
            'rejected' => 'rejected',
            'cancelled', 'expired' => 'cancelled',
            'refunded', 'charged_back' => 'refunded',
            default => 'pending', // pending, in_process, authorized...
        };
    }
}
