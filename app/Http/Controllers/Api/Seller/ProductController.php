<?php

namespace App\Http\Controllers\Api\Seller;

use App\Http\Controllers\Controller;
use App\Jobs\UpdateErpStock;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** "Meus anúncios": criar, editar, pausar, duplicar, promoções e fotos. */
class ProductController extends Controller
{
    /** GET /api/seller/products?status=&q=&low_stock=1 */
    public function index(Request $request): JsonResponse
    {
        $store = $request->user()->store;

        $products = $store->products()
            ->with('images')
            ->withCount('variants')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('title', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%")))
            ->when($request->boolean('low_stock'), fn ($q) => $q->where('stock', '<=', config('marketplace.low_stock_threshold')))
            ->latest()
            ->paginate(20);

        return response()->json($products);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        $this->authorizeOwner($request, $product);

        return response()->json($product->load('images', 'variants'));
    }

    /** Aceita multipart (campo images[]) para enviar as fotos junto. */
    public function store(Request $request): JsonResponse
    {
        $store = $request->user()->store;
        $data = $this->validated($request);

        $product = $store->products()->create($data + [
            'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(6)),
        ]);

        $this->saveImages($request, $product);

        return response()->json($product->load('images'), 201);
    }

    /** POST (multipart) ou PUT/PATCH. Campo remove_image_ids[] apaga fotos existentes. */
    public function update(Request $request, Product $product): JsonResponse
    {
        $this->authorizeOwner($request, $product);

        $data = $this->validated($request, partial: true);
        // Com variações, o estoque do anúncio é a soma delas (ver VariantService).
        if ($product->variants()->exists()) {
            unset($data['stock']);
        }
        $product->update($data);

        foreach ($product->images()->whereIn('id', $request->input('remove_image_ids', []))->get() as $image) {
            $this->deleteImage($image);
        }
        $this->saveImages($request, $product);

        $this->pushStockToErp($product);

        return response()->json($product->fresh('images'));
    }

    /** Edição rápida na listagem: preço, estoque, promoção e status. */
    public function quick(Request $request, Product $product): JsonResponse
    {
        $this->authorizeOwner($request, $product);

        $data = $request->validate([
            'price' => ['sometimes', 'numeric', 'min:0.01'],
            'stock' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', Rule::in(['active', 'paused'])],
            'promo_price' => ['sometimes', 'nullable', 'numeric', 'min:0.01'],
            'promo_ends_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ]);

        $this->assertPromoBelowPrice($data['promo_price'] ?? $product->promo_price, $data['price'] ?? $product->price);

        if (isset($data['stock']) && $product->variants()->exists()) {
            throw ValidationException::withMessages(['stock' => 'Este anúncio tem variações: edite o estoque de cada variação.']);
        }

        $product->update($data);
        $this->pushStockToErp($product);

        return response()->json($product);
    }

    /** Pausa/reativa vários anúncios de uma vez. */
    public function bulkStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::in(['active', 'paused'])],
        ]);

        $affected = $request->user()->store->products()->whereIn('id', $data['ids'])->update(['status' => $data['status']]);

        return response()->json(['updated' => $affected]);
    }

    /** Duplica o anúncio (sem vínculo com ERP), já pausado para revisão. */
    public function duplicate(Request $request, Product $product): JsonResponse
    {
        $this->authorizeOwner($request, $product);

        $copy = $product->replicate(['external_source', 'external_id', 'sold_count', 'views_count', 'slug']);
        $copy->title = Str::limit($product->title.' (cópia)', 160, '');
        $copy->slug = Str::slug($copy->title).'-'.Str::lower(Str::random(6));
        $copy->status = 'paused';
        $copy->sold_count = 0;
        $copy->views_count = 0;
        $copy->save();

        foreach ($product->images as $image) {
            // Imagens são compartilhadas por caminho; ao apagar uma, só removemos o arquivo se ninguém mais o usa.
            $copy->images()->create(['path' => $image->path, 'position' => $image->position]);
        }

        foreach ($product->variants as $variant) {
            $copy->variants()->create($variant->only(['options', 'sku', 'price', 'stock', 'active', 'position']));
        }

        return response()->json($copy->load('images', 'variants'), 201);
    }

    /** Define a foto de capa (vai para a posição 0). */
    public function setCover(Request $request, Product $product, ProductImage $image): JsonResponse
    {
        $this->authorizeOwner($request, $product);
        abort_unless($image->product_id === $product->id, 404);

        $product->images()->where('id', '!=', $image->id)->increment('position');
        $image->update(['position' => 0]);

        return response()->json($product->load('images'));
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        $this->authorizeOwner($request, $product);

        // O histórico dos pedidos referencia o anúncio (FK): quem já vendeu só pode pausar.
        if ($product->orderItems()->exists()) {
            throw ValidationException::withMessages(['product' => 'Este anúncio já tem vendas e não pode ser excluído. Pause-o.']);
        }

        foreach ($product->images as $image) {
            $this->deleteImage($image);
        }
        $product->delete();

        return response()->json(null, 204);
    }

    // ---------------------------------------------------------------

    private function authorizeOwner(Request $request, Product $product): void
    {
        Gate::authorize('manage', $product);
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        $data = $request->validate([
            'title' => [$req, 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => [$req, 'numeric', 'min:0.01'],
            'promo_price' => ['nullable', 'numeric', 'min:0.01'],
            'promo_ends_at' => ['nullable', 'date'],
            'stock' => [$req, 'integer', 'min:0'],
            'sku' => ['nullable', 'string', 'max:60'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'condition' => ['sometimes', Rule::in(['new', 'used'])],
            'status' => ['sometimes', Rule::in(['active', 'paused'])],
            'listing_type' => ['sometimes', Rule::in(array_keys(config('marketplace.commission')))],
            'images' => ['sometimes', 'array', 'max:'.config('marketplace.max_images_per_product')],
            'images.*' => ['image', 'max:4096'],
            'remove_image_ids' => ['sometimes', 'array'],
            'remove_image_ids.*' => ['integer'],
        ]);

        if (array_key_exists('promo_price', $data)) {
            $price = $data['price'] ?? $request->route('product')?->price;
            $this->assertPromoBelowPrice($data['promo_price'], $price);
        }

        return collect($data)->except(['images', 'remove_image_ids'])->all();
    }

    private function assertPromoBelowPrice(mixed $promo, mixed $price): void
    {
        if ($promo !== null && $price !== null && (float) $promo >= (float) $price) {
            throw ValidationException::withMessages(['promo_price' => 'O preço promocional deve ser menor que o preço normal.']);
        }
    }

    private function saveImages(Request $request, Product $product): void
    {
        $files = $request->file('images', []);
        if ($files === []) {
            return;
        }

        $max = config('marketplace.max_images_per_product');
        if ($product->images()->count() + count($files) > $max) {
            throw ValidationException::withMessages(['images' => "Máximo de {$max} fotos por anúncio."]);
        }

        $position = (int) $product->images()->max('position') + 1;
        foreach ($files as $file) {
            $product->images()->create([
                'path' => $file->store("products/{$product->store_id}", 'public'),
                'position' => $position++,
            ]);
        }
    }

    private function deleteImage(ProductImage $image): void
    {
        $shared = ProductImage::where('path', $image->path)->where('id', '!=', $image->id)->exists();

        if (! $shared && ! str_starts_with($image->path, 'http')) {
            Storage::disk('public')->delete($image->path);
        }
        $image->delete();
    }

    /** Se o estoque mudou num produto vindo de ERP, devolve o novo saldo ao ERP. */
    private function pushStockToErp(Product $product): void
    {
        if (! $product->wasChanged('stock') || ! $product->external_source) {
            return;
        }

        $product->store->erpConnections()
            ->where('provider', $product->external_source)
            ->where('status', 'active')
            ->get()
            ->each(fn ($connection) => UpdateErpStock::dispatch($product, $connection));
    }
}
