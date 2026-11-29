<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Regras das variações: substituição do conjunto e estoque total do anúncio. */
class VariantService
{
    /**
     * Substitui o conjunto de variações do anúncio pelo enviado.
     * Linhas com `id` atualizam; sem `id` criam; as que sumiram do envio são removidas.
     *
     * @param list<array{id?: ?int, options: array<string,string>, sku?: ?string, price?: mixed, stock: int, active?: bool}> $rows
     */
    public function sync(Product $product, array $rows): Product
    {
        $this->assertNoDuplicates($rows);

        return DB::transaction(function () use ($product, $rows) {
            $keep = [];

            foreach (array_values($rows) as $position => $row) {
                // find() pelo relacionamento ignora ids de outros anúncios.
                $variant = ! empty($row['id']) ? $product->variants()->find($row['id']) : null;
                $variant ??= new ProductVariant(['product_id' => $product->id]);

                $variant->fill([
                    'options' => $row['options'],
                    'sku' => $row['sku'] ?? null,
                    'price' => $row['price'] ?? null,
                    'stock' => $row['stock'],
                    'active' => $row['active'] ?? true,
                    'position' => $position,
                ])->save();

                $keep[] = $variant->id;
            }

            $product->variants()->whereNotIn('id', $keep)->delete();
            $this->refreshStock($product);

            return $product->load('variants');
        });
    }

    /** O estoque do anúncio é a soma das variações ativas (mantém filtros e alertas funcionando). */
    public function refreshStock(Product $product): void
    {
        if ($product->variants()->exists()) {
            $product->update(['stock' => (int) $product->variants()->where('active', true)->sum('stock')]);
        }
    }

    private function assertNoDuplicates(array $rows): void
    {
        $seen = [];

        foreach ($rows as $i => $row) {
            $options = $row['options'];
            ksort($options);
            $key = mb_strtolower(json_encode($options, JSON_UNESCAPED_UNICODE));

            if (isset($seen[$key])) {
                throw ValidationException::withMessages(["variants.{$i}.options" => 'Combinação repetida de opções.']);
            }
            $seen[$key] = true;
        }
    }
}
