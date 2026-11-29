<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Vitrine pública. O cadastro/edição de anúncios fica em Seller\ProductController. */
class ProductController extends Controller
{
    /**
     * GET /api/products?q=&category=&lat=&lng=&radius_km=&min_price=&max_price=&sort=
     * Sem lat/lng: busca geral. Com lat/lng: só lojas dentro do raio, ordenadas por distância.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'on_sale' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['relevance', 'price_asc', 'price_desc', 'newest', 'best_selling'])],
        ]);

        $query = Product::query()->active()->search($filters['q'] ?? null);

        if (isset($filters['lat'], $filters['lng'])) {
            $query->nearby((float) $filters['lat'], (float) $filters['lng'], (float) ($filters['radius_km'] ?? 10));
        }

        $query
            // Categoria "pai" também traz os anúncios das subcategorias.
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->whereIn('products.category_id',
                \App\Models\Category::where('parent_id', $c)->pluck('id')->push((int) $c)))
            ->when($filters['min_price'] ?? null, fn ($q, $v) => $q->where('products.price', '>=', $v))
            ->when($filters['max_price'] ?? null, fn ($q, $v) => $q->where('products.price', '<=', $v))
            ->when($filters['on_sale'] ?? null, fn ($q) => $q
                ->whereNotNull('products.promo_price')
                ->where(fn ($w) => $w->whereNull('products.promo_ends_at')->orWhere('products.promo_ends_at', '>', now())));

        match ($filters['sort'] ?? null) {
            'price_asc' => $query->reorder('products.price'),
            'price_desc' => $query->reorder('products.price', 'desc'),
            'newest' => $query->reorder('products.created_at', 'desc'),
            'best_selling' => $query->reorder('products.sold_count', 'desc'),
            default => null,
        };

        return response()->json(
            $query->with(['images', 'store:id,name,slug,city,state,neighborhood'])
                ->withCount('reviews')
                ->withAvg('reviews', 'rating')
                ->paginate(24)
        );
    }

    public function show(string $slug): JsonResponse
    {
        $product = Product::where('slug', $slug)
            ->with(['images', 'store', 'category', 'variants' => fn ($q) => $q->where('active', true)])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->firstOrFail();

        $product->increment('views_count');
        $product->store->setAttribute('accepts_online_payments', $product->store->acceptsOnlinePayments());

        return response()->json($product);
    }
}
