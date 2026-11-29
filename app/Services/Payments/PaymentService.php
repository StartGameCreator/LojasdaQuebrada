<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Jobs\RefundPayment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
use App\Models\StorePaymentAccount;
use App\Models\User;
use App\Services\OrderService;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Exceptions\PaymentException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Orquestra cobranças online: cria, reaproveita, confirma por webhook e estorna. */
class PaymentService
{
    public const PROVIDER = 'mercadopago';

    public function __construct(private OrderService $orders) {}

    public function accountFor(Store $store): ?StorePaymentAccount
    {
        return StorePaymentAccount::where('store_id', $store->id)
            ->where('provider', self::PROVIDER)
            ->where('active', true)
            ->first();
    }

    public function gateway(StorePaymentAccount $account): PaymentGateway
    {
        $class = config("payments.gateways.{$account->provider}");

        return new $class($account->credentials['access_token'] ?? '');
    }

    /** A loja consegue receber online? */
    public function storeAcceptsOnline(Store $store): bool
    {
        return $this->accountFor($store) !== null;
    }

    /**
     * Inicia (ou reaproveita) a cobrança online de um pedido pendente.
     *
     * @param 'pix'|'card' $method
     */
    public function start(Order $order, User $buyer, string $method): Payment
    {
        if ($order->status !== OrderStatus::Pending) {
            throw ValidationException::withMessages(['order' => 'Este pedido não está aguardando pagamento.']);
        }
        if ($order->expires_at && $order->expires_at->isPast()) {
            throw ValidationException::withMessages(['order' => 'O prazo para pagar este pedido expirou.']);
        }

        $account = $this->accountFor($order->store)
            ?? throw ValidationException::withMessages(['method' => 'Esta loja não recebe pagamentos online.']);

        // Reaproveita cobrança pendente do mesmo método (evita QR duplicado a cada clique).
        $existing = $order->payments()->where('method', $method)->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest()->first();
        if ($existing) {
            return $existing;
        }

        $gateway = $this->gateway($account);
        $notificationUrl = $this->webhookUrl($order->store);

        return $method === 'pix'
            ? $gateway->createPix($order, $buyer->email, $notificationUrl)
            : $gateway->createCheckout($order, $buyer->email, $notificationUrl, rtrim(config('marketplace.frontend_url'), '/').'/compras');
    }

    public function webhookUrl(Store $store): string
    {
        return rtrim(config('payments.webhook_base_url'), '/').'/api/webhooks/payments/'.self::PROVIDER.'/'.$store->id;
    }

    /**
     * Processa aviso do provedor: consulta o pagamento (fonte da verdade), confere pedido/valor
     * e confirma o pedido se aprovado. Idempotente.
     */
    public function syncFromProvider(Store $store, string $externalId): ?Payment
    {
        $account = $this->accountFor($store);
        if (! $account) {
            return null;
        }

        try {
            $info = $this->gateway($account)->fetch($externalId);
        } catch (PaymentException) {
            return null;
        }

        return DB::transaction(function () use ($store, $info) {
            $order = $info['order_id'] ? Order::whereKey($info['order_id'])->where('store_id', $store->id)->lockForUpdate()->first() : null;
            if (! $order) {
                return null; // pagamento de outro pedido/loja: ignora
            }

            // Valor divergente = não confia (nunca confirma pedido com valor errado).
            if (abs($info['amount'] - (float) $order->total) > 0.01) {
                return null;
            }

            // Pix já tem linha com external_id; cartão (checkout) tem linha sem external_id até pagar.
            $payment = $order->payments()->where('external_id', $info['external_id'])->first()
                ?? $order->payments()->where('method', 'card')->whereNull('external_id')->latest()->first()
                ?? $order->payments()->create([
                    'provider' => self::PROVIDER, 'method' => 'card', 'amount' => $order->total,
                ]);

            if ($payment->status === 'refunded' || ($payment->status === 'approved' && $info['status'] === 'pending')) {
                return $payment;
            }

            $newApproval = $payment->status !== 'approved' && $info['status'] === 'approved';
            $payment->update([
                'external_id' => $info['external_id'],
                'status' => $info['status'],
                'paid_at' => $info['status'] === 'approved' ? ($payment->paid_at ?? now()) : $payment->paid_at,
                'raw' => $info['raw'],
            ]);

            if ($newApproval && $order->status === OrderStatus::Cancelled) {
                RefundPayment::dispatch($order)->afterCommit();
            } elseif ($info['status'] === 'approved') {
                $this->orders->markPaid($order);
            }

            return $payment;
        });
    }

    /** Estorna pagamentos aprovados do pedido (chamado ao cancelar). */
    public function refundOrder(Order $order): void
    {
        $account = $this->accountFor($order->store);
        if (! $account) {
            return;
        }

        foreach ($order->payments()->where('status', 'approved')->get() as $payment) {
            $this->gateway($account)->refund($payment);
            $payment->update(['status' => 'refunded']);
        }
    }
}
