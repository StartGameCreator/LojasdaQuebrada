<?php

namespace App\Services\Erp;

use App\Models\ErpConnection;
use App\Models\Product;
use App\Services\Erp\DTO\ErpProduct;
use Illuminate\Support\Str;

/**
 * Importa/atualiza produtos do ERP para o catálogo da loja (upsert por external_id).
 */
class ProductSyncService
{
    public function __construct(private ErpManager $manager) {}

    /** @return array{created:int, updated:int} */
    public function syncAll(ErpConnection $connection): array
    {
        $provider = $this->manager->for($connection);
        $stats = ['created' => 0, 'updated' => 0];

        for ($page = 1; $page <= config('erp.sync.max_pages'); $page++) {
            $items = $provider->fetchProducts($page);
            if ($items === []) {
                break;
            }

            foreach ($items as $item) {
                $this->upsert($connection, $item) ? $stats['created']++ : $stats['updated']++;
            }
        }

        $connection->update(['last_synced_at' => now(), 'status' => 'active']);

        return $stats;
    }

    public function syncOne(ErpConnection $connection, string $externalId, int $stock): void
    {
        Product::where([
            'store_id' => $connection->store_id,
            'external_source' => $connection->provider,
            'external_id' => $externalId,
        ])->update(['stock' => $stock]);
    }

    /** @return bool true se criou, false se atualizou */
    private function upsert(ErpConnection $connection, ErpProduct $item): bool
    {
        $product = Product::firstOrNew([
            'store_id' => $connection->store_id,
            'external_source' => $connection->provider,
            'external_id' => $item->externalId,
        ]);

        $created = ! $product->exists;

        $product->fill([
            'title' => $item->title,
            'price' => $item->price,
            'stock' => $item->stock,
            'sku' => $item->sku,
            'status' => $item->active ? 'active' : 'paused',
        ]);

        if ($created) {
            $product->slug = Str::slug($item->title).'-'.Str::lower(Str::random(6));
            $product->description = $item->description;
        }

        $product->save();

        return $created;
    }
}
