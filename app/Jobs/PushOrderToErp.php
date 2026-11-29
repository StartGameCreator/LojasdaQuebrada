<?php

namespace App\Jobs;

use App\Models\ErpConnection;
use App\Models\Order;
use App\Services\Erp\ErpManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class PushOrderToErp implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public Order $order, public ErpConnection $connection) {}

    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(ErpManager $manager): void
    {
        $externalId = $manager->for($this->connection)->pushOrder($this->order);

        $this->order->update(['external_id' => $externalId]);
        $this->connection->log('order', 'success', "Pedido #{$this->order->id} enviado", ['external_id' => $externalId]);
    }

    public function failed(Throwable $e): void
    {
        $this->connection->log('order', 'error', "Pedido #{$this->order->id}: {$e->getMessage()}");
    }
}
