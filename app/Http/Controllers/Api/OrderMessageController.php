<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderMessage;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Conversa pós-venda entre comprador e lojista, uma por pedido. */
class OrderMessageController extends Controller
{
    public function __construct(private Notifier $notifier) {}

    /** GET /api/orders/{order}/messages — devolve a conversa e marca como lidas as do outro lado. */
    public function index(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('participate', $order);

        $order->messages()
            ->whereNull('read_at')
            ->where('user_id', '!=', $request->user()->id)
            ->update(['read_at' => now()]);

        return response()->json([
            'data' => $order->messages()->with('author:id,name')->oldest()->get(),
        ]);
    }

    public function store(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('participate', $order);

        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000']]);

        $message = $order->messages()->create([
            'user_id' => $request->user()->id,
            'body' => trim($data['body']),
        ]);

        $this->notifier->newMessage($message);

        return response()->json($message->load('author:id,name'), 201);
    }

    /** GET /api/messages/unread — { "<order_id>": quantidade } de mensagens não lidas por pedido. */
    public function unread(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $counts = OrderMessage::query()
            ->whereNull('read_at')
            ->where('user_id', '!=', $userId)
            ->whereHas('order', fn ($q) => $q
                ->where('buyer_id', $userId)
                ->orWhereHas('store', fn ($s) => $s->where('user_id', $userId)))
            ->selectRaw('order_id, COUNT(*) as total')
            ->groupBy('order_id')
            ->pluck('total', 'order_id');

        return response()->json($counts);
    }
}
