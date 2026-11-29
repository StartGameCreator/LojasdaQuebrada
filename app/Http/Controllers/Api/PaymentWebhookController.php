<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook do provedor de pagamento. Não confiamos no corpo: só extraímos o id do pagamento
 * e consultamos o provedor com o token da loja (PaymentService::syncFromProvider).
 *
 * POST /api/webhooks/payments/mercadopago/{store}
 */
class PaymentWebhookController extends Controller
{
    public function handle(Request $request, string $provider, Store $store, PaymentService $payments): JsonResponse
    {
        abort_unless($provider === PaymentService::PROVIDER, 404);

        $type = $request->input('type', $request->query('type', $request->query('topic')));
        // PHP troca o ponto por "_" em nomes de query string: "data.id" chega como "data_id".
        $id = $request->input('data.id', $request->query('data_id', $request->query('id')));

        if ($type === 'payment' && $id) {
            $payments->syncFromProvider($store, (string) $id);
        }

        // Sempre 200 rápido: o provedor reenvia se receber erro.
        return response()->json(['ok' => true]);
    }
}
