<?php

namespace App\Http\Controllers\Api\Seller;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\VariantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Variações do anúncio (cor, tamanho…), cada uma com estoque e, opcionalmente, preço próprio. */
class VariantController extends Controller
{
    public function __construct(private VariantService $variants) {}

    /** PUT /api/seller/products/{product}/variants  { variants: [{id?, options:{Cor:"Azul"}, sku?, price?, stock, active?}] } */
    public function sync(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('manage', $product);

        $data = $request->validate([
            'variants' => ['present', 'array', 'max:100'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.options' => ['required', 'array', 'min:1', 'max:3'],
            'variants.*.options.*' => ['required', 'string', 'max:40'],
            'variants.*.sku' => ['nullable', 'string', 'max:60'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0.01'],
            'variants.*.stock' => ['required', 'integer', 'min:0'],
            'variants.*.active' => ['sometimes', 'boolean'],
        ]);

        return response()->json($this->variants->sync($product, $data['variants']));
    }
}
