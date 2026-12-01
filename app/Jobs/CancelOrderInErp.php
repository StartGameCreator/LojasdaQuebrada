<?php

namespace App\Jobs;

use App\Models\ErpConnection;
use App\Models\Order;
use App\Services\Erp\Contracts\CancelsOrders;
use App\Services\Erp\ErpManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Pedido cancelado aqui: cancela também no ERP (libera o estoque reservado lá). */
class CancelOrderInErp implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public Order $order, public ErpConnection $erpConnection) {}

    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(ErpManager $manager): void
    {
        $provider = $manager->for($this->erpConnection);
        if (! $provider instanceof CancelsOrders) {
            return;
        }
        $provider->cancelOrder((string) $this->order->id);
        $this->erpConnection->log('order', 'success', "Pedido #{$this->order->id} cancelado no ERP");
    }

    public function failed(Throwable $e): void
    {
        $this->erpConnection->log('order', 'error', "Cancelar pedido #{$this->order->id}: {$e->getMessage()}");
    }
}
