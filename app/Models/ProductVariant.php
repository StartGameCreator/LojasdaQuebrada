<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    protected $fillable = ['product_id', 'options', 'sku', 'price', 'stock', 'active', 'position'];

    protected $appends = ['label', 'current_price'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'price' => 'decimal:2',
            'stock' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** "Azul / M" */
    public function getLabelAttribute(): string
    {
        return collect($this->options ?? [])->values()->implode(' / ');
    }

    /** Preço próprio da variação; sem ele vale o preço (e a promoção) do anúncio. */
    public function getCurrentPriceAttribute(): string
    {
        return $this->price !== null ? $this->price : $this->product->current_price;
    }
}
