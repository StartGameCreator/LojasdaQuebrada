<?php

namespace App\Jobs;

use App\Models\ErpConnection;
use App\Models\Product;
use App\Services\Erp\ErpManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Envia ao ERP o estoque alterado manualmente no painel do lojista. */
class UpdateErpStock implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public Product $product, public ErpConnection $erpConnection) {}

    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(ErpManager $manager): void
    {
        $manager->for($this->erpConnection)->updateStock($this->product->external_id, $this->product->stock);

        $this->erpConnection->log('stock', 'success', "Estoque de \"{$this->product->title}\" → {$this->product->stock}");
    }

    public function failed(Throwable $e): void
    {
        $this->erpConnection->log('stock', 'error', "{$this->product->title}: {$e->getMessage()}");
    }
}
