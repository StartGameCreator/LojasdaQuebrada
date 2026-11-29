<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Jobs\RefundPayment;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Regras de negócio do ciclo de vida do pedido (usadas por comprador, lojista e sistema). */
class OrderService
{
    public function __construct(private Notifier $notifier) {}

    /**
     * Aplica uma transição de status validada pela máquina de estados.
     *
     * @param array{tracking_code?: ?string, carrier?: ?string, cancel_reason?: ?string} $extra
     */
    public function transition(Order $order, OrderStatus $to, array $extra = []): Order
    {
        if (! in_array($to, $order->status->allowedNext($order->delivery_method), true)) {
            throw ValidationException::withMessages([
                'status' => "Não é possível mudar de \"{$order->status->label()}\" para \"{$to->label()}\".",
            ]);
        }

        if ($to === OrderStatus::Cancelled) {
            return $this->cancel($order, $extra['cancel_reason'] ?? 'Cancelado pelo vendedor', notify: 'buyer');
        }

        $updated = DB::transaction(function () use ($order, $to, $extra) {
            $attributes = ['status' => $to];

            if ($to === OrderStatus::OutForDelivery) {
                $attributes += [
                    'shipped_at' => now(),
                    'carrier' => $extra['carrier'] ?? null,
                    'tracking_code' => $extra['tracking_code'] ?? null,
                ];
            }

            if ($to === OrderStatus::Completed) {
                $attributes['delivered_at'] = now();

                foreach ($order->items as $item) {
                    Product::whereKey($item->product_id)->increment('sold_count', $item->quantity);
                }
            }

            $order->update($attributes);

            return $order;
        });

        $this->notifier->orderStatus($updated);

        return $updated;
    }

    /** Confirmação automática de pagamento online (webhook). Idempotente. */
    public function markPaid(Order $order): Order
    {
        if ($order->status === OrderStatus::Pending) {
            $order->update(['status' => OrderStatus::Paid, 'expires_at' => null]);
            $this->notifier->orderPaid($order);
        }

        return $order;
    }

    /** Cancela devolvendo estoque, liberando o cupom e estornando pagamento online aprovado. */
    /** @param 'buyer'|'seller'|null $notify quem deve ser avisado do cancelamento (null = ninguém) */
    public function cancel(Order $order, string $reason, ?string $notify = null): Order
    {
        $order = DB::transaction(function () use ($order, $reason) {
            foreach ($order->items as $item) {
                Product::whereKey($item->product_id)->increment('stock', $item->quantity);

                if ($item->variant_id) {
                    ProductVariant::whereKey($item->variant_id)->increment('stock', $item->quantity);
                }
            }

            if ($order->coupon_id) {
                Coupon::whereKey($order->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
            }

            // Cobranças ainda em aberto deixam de valer.
            $order->payments()->where('status', 'pending')->update(['status' => 'cancelled']);

            $order->update(['status' => OrderStatus::Cancelled, 'cancel_reason' => $reason, 'expires_at' => null]);

            return $order;
        });

        if ($order->payments()->where('status', 'approved')->exists()) {
            RefundPayment::dispatch($order);
        }

        if ($notify) {
            $this->notifier->orderCancelled($order, $notify);
        }

        return $order;
    }

    /** Comissão do marketplace sobre os itens (taxa depende do tipo de anúncio). */
    public function commissionFor(iterable $lines): float
    {
        $total = 0.0;

        foreach ($lines as $line) {
            $rate = config("marketplace.commission.{$line['listing_type']}", config('marketplace.commission.classic'));
            $total += $line['unit_price'] * $line['quantity'] * $rate;
        }

        return round($total, 2);
    }
}
