<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Console\Command;

class ExpirePendingOrders extends Command
{
    protected $signature = 'orders:expire-pending';

    protected $description = 'Cancela pedidos com pagamento online não pago após o prazo e devolve o estoque';

    public function handle(OrderService $orders): int
    {
        $count = 0;

        Order::where('status', OrderStatus::Pending->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->with('items')
            ->each(function (Order $order) use ($orders, &$count) {
                // Pagamento aprovado cujo webhook ainda não chegou não deve ser cancelado.
                if ($order->payments()->where('status', 'approved')->exists()) {
                    $orders->markPaid($order);

                    return;
                }
                $orders->cancel($order, 'Pagamento não realizado no prazo', notify: 'buyer');
                $count++;
            });

        $this->info("{$count} pedido(s) expirado(s).");

        return self::SUCCESS;
    }
}
