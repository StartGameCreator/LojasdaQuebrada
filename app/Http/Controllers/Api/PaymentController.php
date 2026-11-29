<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payments\Exceptions\PaymentException;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Pagamento online do pedido (lado do comprador). */
class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    /** POST /api/orders/{order}/pay { method: pix|card } */
    public function pay(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('buy', $order);

        $data = $request->validate(['method' => ['required', Rule::in(['pix', 'card'])]]);

        try {
            $payment = $this->payments->start($order->loadMissing('store'), $request->user(), $data['method']);
        } catch (PaymentException $e) {
            report($e);
            throw ValidationException::withMessages(['method' => 'Não foi possível gerar a cobrança agora. Tente novamente.']);
        }

        return response()->json($payment, 201);
    }

    /** GET /api/orders/{order}/payment — última cobrança (usado no polling da tela do Pix). */
    public function show(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('buy', $order);

        return response()->json([
            'order_status' => $order->status,
            'payment' => $order->payments()->latest()->first(),
        ]);
    }

    /**
     * POST /api/orders/{order}/payment/refresh — consulta o provedor na hora.
     * Útil em desenvolvimento (sem webhook público) e como "já paguei".
     */
    public function refresh(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('buy', $order);

        $payment = $order->payments()->whereNotNull('external_id')->latest()->first();
        if ($payment) {
            $this->payments->syncFromProvider($order->store, $payment->external_id);
        }

        return $this->show($request, $order->fresh());
    }
}
