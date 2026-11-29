<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id', 'category_id', 'title', 'slug', 'description',
        'price', 'promo_price', 'promo_ends_at', 'stock', 'sku', 'condition', 'status', 'listing_type',
        'external_source', 'external_id',
    ];

    protected $appends = ['current_price', 'on_sale'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'promo_price' => 'decimal:2',
            'promo_ends_at' => 'datetime',
            'stock' => 'integer',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ProductQuestion::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** Promoção válida agora? */
    public function getOnSaleAttribute(): bool
    {
        return $this->promo_price !== null
            && (float) $this->promo_price < (float) $this->price
            && ($this->promo_ends_at === null || $this->promo_ends_at->isFuture());
    }

    /** Preço que o comprador realmente paga. */
    public function getCurrentPriceAttribute(): string
    {
        return $this->on_sale ? $this->promo_price : $this->price;
    }

    /** Visível na vitrine: ativo, com estoque e de loja que não está em modo férias. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('products.status', 'active')
            ->where('products.stock', '>', 0)
            ->whereHas('store', fn ($q) => $q->where('vacation_mode', false));
    }

    /** Busca textual simples (LIKE). Troque por Scout/Meilisearch quando crescer. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('products.title', 'like', "%{$term}%")
              ->orWhere('products.description', 'like', "%{$term}%");
        });
    }

    /**
     * Diferencial local: produtos de lojas num raio (km) a partir de um ponto (Haversine).
     * Adiciona a coluna calculada `distance_km`.
     */
    public function scopeNearby(Builder $query, float $lat, float $lng, float $radiusKm): Builder
    {
        // SQLite não tem LEAST(); o equivalente escalar dele é MIN(a, b).
        $least = $query->getConnection()->getDriverName() === 'sqlite' ? 'min' : 'least';
        $haversine = "(6371 * acos({$least}(1, cos(radians(?)) * cos(radians(stores.lat))
            * cos(radians(stores.lng) - radians(?)) + sin(radians(?)) * sin(radians(stores.lat)))))";

        return $query
            ->join('stores', 'stores.id', '=', 'products.store_id')
            ->whereNotNull('stores.lat')
            ->select('products.*')
            ->selectRaw("{$haversine} as distance_km", [$lat, $lng, $lat])
            ->whereRaw("{$haversine} <= CAST(? AS DECIMAL(10, 4))", [$lat, $lng, $lat, $radiusKm])
            ->orderBy('distance_km');
    }
}
