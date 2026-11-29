<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ErpConnection;
use App\Models\Store;
use App\Services\Erp\BlingOAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/** Conectar o Bling sem colar tokens: o lojista autoriza no Bling e volta para o painel. */
class BlingOAuthController extends Controller
{
    public function __construct(private BlingOAuth $oauth) {}

    /** GET /api/seller/erp/bling/authorize → { url } para onde o navegador deve ir. */
    public function url(Request $request): JsonResponse
    {
        abort_unless($this->oauth->configured(), 422, 'O Bling não está configurado no servidor (BLING_CLIENT_ID / BLING_CLIENT_SECRET).');

        // "state" criptografado com a APP_KEY: amarra o retorno à loja e expira em 10 minutos (anti-CSRF).
        $state = Crypt::encryptString(json_encode([
            'store' => $request->user()->store->id,
            'exp' => now()->addMinutes(10)->timestamp,
        ]));

        return response()->json(['url' => $this->oauth->authorizationUrl($state)]);
    }

    /** GET /api/erp/bling/callback?code=&state= — rota pública: quem chama é o navegador, vindo do Bling. */
    public function callback(Request $request): RedirectResponse
    {
        $back = rtrim(config('marketplace.frontend_url'), '/').'/vendedor/integracoes';

        try {
            $payload = json_decode(Crypt::decryptString((string) $request->query('state')), true);
            abort_if(! is_array($payload) || ($payload['exp'] ?? 0) < time(), 400, 'Autorização expirada.');

            $code = $request->query('code');
            abort_if(! is_string($code) || $code === '', 400, 'Autorização negada.');

            $store = Store::findOrFail($payload['store']);
            $credentials = $this->oauth->exchange($code);

            $existing = ErpConnection::where(['store_id' => $store->id, 'provider' => 'bling'])->first();

            ErpConnection::updateOrCreate(
                ['store_id' => $store->id, 'provider' => 'bling'],
                [
                    'credentials' => $credentials,
                    'status' => 'active',
                    'token_expires_at' => now()->setTimestamp($credentials['expires_at']),
                    'settings' => $existing?->settings ?? ['webhook_secret' => Str::random(40)],
                ],
            );

            return redirect()->away("{$back}?bling=connected");
        } catch (Throwable $e) {
            report($e);

            return redirect()->away("{$back}?bling=error");
        }
    }
}
