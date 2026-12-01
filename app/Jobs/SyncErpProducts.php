<?php

namespace App\Jobs;

use App\Models\ErpConnection;
use App\Services\Erp\ProductSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncErpProducts implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 600;

    public function __construct(public ErpConnection $erpConnection) {}

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(ProductSyncService $service): void
    {
        $stats = $service->syncAll($this->erpConnection);

        $this->erpConnection->log('products', 'success', 'Sincronização concluída', $stats);
    }

    public function failed(Throwable $e): void
    {
        $this->erpConnection->update(['status' => 'error']);
        $this->erpConnection->log('products', 'error', $e->getMessage());
    }
}
