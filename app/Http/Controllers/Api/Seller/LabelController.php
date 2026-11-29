<?php

namespace App\Http\Controllers\Api\Seller;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Dados das etiquetas de envio. O desenho (10x15 cm, código de barras) é feito no front, ao imprimir. */
class LabelController extends Controller
{
    /** Pedidos que já podem ser separados/despachados: pagos e ainda não cancelados. */
    private const PRINTABLE = [
        OrderStatus::Paid, OrderStatus::Preparing, OrderStatus::ReadyForPickup,
        OrderStatus::OutForDelivery, OrderStatus::Completed,
    ];

    /** POST /api/seller/orders/labels { ids: [1,2,3] } — devolve uma etiqueta por pedido e marca como impressa. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer'],
        ]);

        $orders = Order::whereIn('id', array_unique($data['ids']))
            ->with(['items', 'buyer:id,name,phone', 'store'])
            ->orderBy('id')
            ->get();

        abort_if($orders->count() !== count(array_unique($data['ids'])), 404, 'Pedido não encontrado.');

        foreach ($orders as $order) {
            Gate::authorize('manage', $order);

            if (! in_array($order->status, self::PRINTABLE, true)) {
                throw ValidationException::withMessages([
                    'ids' => "O pedido #{$order->id} ainda não pode ter etiqueta (aguardando pagamento ou cancelado).",
                ]);
            }
        }

        $labels = $orders->map(fn (Order $order) => $this->label($order))->values();

        Order::whereIn('id', $orders->pluck('id'))->whereNull('label_printed_at')->update(['label_printed_at' => now()]);

        return response()->json($labels);
    }

    private function label(Order $order): array
    {
        $store = $order->store;
        $pickup = $order->delivery_method->value === 'pickup';

        return [
            'order_id' => $order->id,
            // Só caracteres aceitos no Code 128 B; é o que o leitor de código de barras devolve.
            'code' => 'LNR'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT),
            'delivery_method' => $order->delivery_method->value,
            'sender' => [
                'name' => $store->name,
                'address' => $store->address,
                'neighborhood' => $store->neighborhood,
                'city' => $store->city,
                'state' => $store->state,
                'zip' => $store->zip,
                'phone' => $store->whatsapp,
            ],
            'recipient' => [
                'name' => $order->buyer->name,
                'phone' => $order->buyer->phone,
                'address' => $pickup ? null : ($order->delivery_address['text'] ?? null),
            ],
            'items' => $order->items->map(fn ($i) => [
                'quantity' => $i->quantity,
                'title' => $i->title,
                'variant' => $i->variant_label,
            ])->values(),
            'total_quantity' => $order->items->sum('quantity'),
            'carrier' => $order->carrier,
            'tracking_code' => $order->tracking_code,
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }
}
