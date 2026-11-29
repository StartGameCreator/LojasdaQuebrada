<?php

namespace App\Http\Controllers\Api\Seller;

use App\Http\Controllers\Controller;
use App\Models\StorePaymentAccount;
use App\Services\Payments\Exceptions\PaymentException;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Conta de recebimento online (Mercado Pago) do lojista. */
class PaymentAccountController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function show(Request $request): JsonResponse
    {
        $store = $request->user()->store;

        return response()->json([
            'connected' => $this->payments->accountFor($store) !== null,
            'provider' => PaymentService::PROVIDER,
            'accepts_pay_on_pickup' => $store->accepts_pay_on_pickup,
            'webhook_url' => $this->payments->webhookUrl($store),
        ]);
    }

    /** PUT /api/seller/payment-account { access_token } — valida o token antes de salvar. */
    public function connect(Request $request): JsonResponse
    {
        $store = $request->user()->store;
        $data = $request->validate(['access_token' => ['required', 'string', 'min:20', 'max:300']]);

        $account = new StorePaymentAccount([
            'store_id' => $store->id,
            'provider' => PaymentService::PROVIDER,
            'credentials' => ['access_token' => $data['access_token']],
        ]);

        try {
            $info = $this->payments->gateway($account)->verifyCredentials();
        } catch (PaymentException) {
            throw ValidationException::withMessages(['access_token' => 'Token inválido ou sem permissão. Confira no painel do Mercado Pago.']);
        }

        StorePaymentAccount::updateOrCreate(
            ['store_id' => $store->id, 'provider' => PaymentService::PROVIDER],
            ['credentials' => $account->credentials, 'active' => true],
        );

        return response()->json(['connected' => true, 'account' => $info]);
    }

    public function disconnect(Request $request): JsonResponse
    {
        StorePaymentAccount::where('store_id', $request->user()->store->id)->delete();

        return response()->json(null, 204);
    }
}
