<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReviewController extends Controller
{
    /** Público: avaliações do anúncio. */
    public function forProduct(Product $product): JsonResponse
    {
        return response()->json(
            $product->reviews()->with('author:id,name')->latest()->paginate(10)
        );
    }

    /** Comprador avalia um item de pedido concluído (uma avaliação por item). */
    public function store(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('buy', $order);
        abort_unless($order->status === OrderStatus::Completed, 422, 'Você só pode avaliar pedidos concluídos.');

        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        abort_unless($order->items()->where('product_id', $data['product_id'])->exists(), 422, 'Produto não pertence ao pedido.');
        abort_if(Review::where('order_id', $order->id)->where('product_id', $data['product_id'])->exists(), 409, 'Você já avaliou este produto.');

        $review = Review::create($data + [
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'user_id' => $request->user()->id,
        ]);

        return response()->json($review, 201);
    }

    /** Lojista: avaliações recebidas. */
    public function received(Request $request): JsonResponse
    {
        return response()->json(
            Review::where('store_id', $request->user()->store->id)
                ->with(['product:id,title,slug', 'author:id,name'])
                ->latest()
                ->paginate(20)
        );
    }
}
