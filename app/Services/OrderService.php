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
        if ($to === OrderStatus::Cancelled) {
            return $this->cancel($order, $extra['cancel_reason'] ?? 'Cancelado pelo vendedor', notify: 'buyer');
        }

        $updated = DB::transaction(function () use ($order, $to, $extra) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($to, $order->status->allowedNext($order->delivery_method), true)) {
                throw ValidationException::withMessages([
                    'status' => "Não é possível mudar de {$order->status->label()} para {$to->label()}.",
                ]);
            }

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
        $changed = Order::whereKey($order->id)->where('status', OrderStatus::Pending->value)
            ->update(['status' => OrderStatus::Paid->value, 'expires_at' => null]);

        $order->refresh();
        if ($changed) {
            DB::afterCommit(fn () => $this->notifier->orderPaid($order));
        }

        return $order;
    }

    /** @param 'buyer'|'seller'|null $notify */
    public function cancel(Order $order, string $reason, ?string $notify = null, bool $byBuyer = false): Order
    {
        return DB::transaction(function () use ($order, $reason, $notify, $byBuyer) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $allowed = $byBuyer
                ? in_array($order->status, [OrderStatus::Pending, OrderStatus::Paid], true)
                : in_array(OrderStatus::Cancelled, $order->status->allowedNext($order->delivery_method), true);

            if (! $allowed) {
                throw ValidationException::withMessages(['status' => 'Este pedido não pode mais ser cancelado.']);
            }

            return $this->cancelLocked($order, $reason, $notify);
        });
    }

    public function expire(Order $order): bool
    {
        return DB::transaction(function () use ($order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->status !== OrderStatus::Pending || ! $order->expires_at?->isPast()) {
                return false;
            }

            if ($order->payments()->where('status', 'approved')->exists()) {
                $this->markPaid($order);

                return false;
            }

            $this->cancelLocked($order, 'Pagamento não realizado no prazo', 'buyer');

            return true;
        });
    }

    /** O pedido é carregado com lock pelo chamador antes de aplicar os efeitos. */
    private function cancelLocked(Order $order, string $reason, ?string $notify): Order
    {
        foreach ($order->items as $item) {
            Product::whereKey($item->product_id)->increment('stock', $item->quantity);

            if ($item->variant_id) {
                ProductVariant::whereKey($item->variant_id)->increment('stock', $item->quantity);
            }
        }

        if ($order->coupon_id) {
            Coupon::whereKey($order->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
        }

        $order->payments()->where('status', 'pending')->update(['status' => 'cancelled']);
        $order->update(['status' => OrderStatus::Cancelled, 'cancel_reason' => $reason, 'expires_at' => null]);

        if ($order->payments()->where('status', 'approved')->exists()) {
            RefundPayment::dispatch($order)->afterCommit();
        }

        if ($notify) {
            DB::afterCommit(fn () => $this->notifier->orderCancelled($order, $notify));
        }

        // ERPs que aceitam cancelamento (ex.: LojanaRua) liberam a reserva de estoque lá.
        $order->store->erpConnections()->where('status', 'active')->get()
            ->filter(fn ($conn) => is_subclass_of((string) config("erp.providers.{$conn->provider}"), \App\Services\Erp\Contracts\CancelsOrders::class))
            ->each(fn ($conn) => \App\Jobs\CancelOrderInErp::dispatch($order, $conn)->afterCommit());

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
