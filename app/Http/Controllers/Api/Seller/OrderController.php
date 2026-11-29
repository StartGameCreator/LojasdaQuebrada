<?php

namespace App\Http\Controllers\Api\Seller;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** "Vendas": lista de pedidos recebidos e avanço do status (preparar, despachar, concluir, cancelar). */
class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    /** GET /api/seller/orders?status=&q= */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::enum(OrderStatus::class)]]);

        $orders = Order::where('store_id', $request->user()->store->id)
            ->with(['items', 'buyer:id,name,phone'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('id', (int) ltrim($term, '#'))
                ->orWhereHas('buyer', fn ($b) => $b->where('name', 'like', "%{$term}%"))))
            ->latest()
            ->paginate(20);

        return response()->json($orders);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOwner($request, $order);

        return response()->json($order->load(['items.product.images', 'buyer:id,name,phone,email', 'coupon:id,code']));
    }

    /**
     * PATCH /api/seller/orders/{order}/status
     * { status, tracking_code?, carrier?, cancel_reason? } — transições validadas em OrderService.
     */
    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOwner($request, $order);

        $data = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'tracking_code' => ['nullable', 'string', 'max:60'],
            'carrier' => ['nullable', 'string', 'max:60'],
            'cancel_reason' => ['required_if:status,cancelled', 'nullable', 'string', 'max:255'],
        ]);

        // Pedido pago online é confirmado só pelo webhook do provedor.
        if ($data['status'] === OrderStatus::Paid->value && $order->payment_method !== 'on_pickup') {
            throw ValidationException::withMessages(['status' => 'Pagamentos online são confirmados automaticamente.']);
        }

        $order->loadMissing('items');
        $updated = $this->orders->transition($order, OrderStatus::from($data['status']), $data);

        return response()->json($updated->fresh(['items', 'buyer:id,name,phone']));
    }

    private function authorizeOwner(Request $request, Order $order): void
    {
        Gate::authorize('manage', $order);
    }
}
