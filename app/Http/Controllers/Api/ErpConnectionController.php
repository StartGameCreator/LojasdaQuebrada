<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncErpProducts;
use App\Models\ErpConnection;
use App\Services\Erp\ErpManager;
use App\Services\Erp\Exceptions\ErpException;
use App\Services\Erp\LojaNaRuaConnector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ErpConnectionController extends Controller
{
    public function __construct(private ErpManager $manager) {}

    public function providers(): JsonResponse
    {
        return response()->json($this->manager->availableProviders());
    }

    public function index(Request $request): JsonResponse
    {
        $store = $this->sellerStore($request);

        return response()->json($store->erpConnections()->withCount('logs')->get());
    }

    /**
     * POST /api/erp/connections
     * Bling: { provider:"bling", credentials:{access_token, refresh_token, expires_at} }
     * Tiny:  { provider:"tiny",  credentials:{token} }
     */
    public function store(Request $request): JsonResponse
    {
        $store = $this->sellerStore($request);

        $data = $request->validate([
            // LojanaRua não aceita token colado: a conexão é criada pelo botão "Ativar" (connectLojaNaRua).
            'provider' => ['required', Rule::in(array_diff($this->manager->availableProviders(), ['lojanarua']))],
            'credentials' => ['required', 'array'],
        ]);

        $connection = ErpConnection::updateOrCreate(
            ['store_id' => $store->id, 'provider' => $data['provider']],
            [
                'credentials' => $data['credentials'],
                'status' => 'active',
                'settings' => ['webhook_secret' => Str::random(40)],
            ]
        );

        // credentials ficam ocultas (propriedade $hidden do model); o segredo do webhook
        // é devolvido uma única vez para o lojista configurar no ERP.
        return response()->json([
            'connection' => $connection->loadCount('logs'),
            'webhook_url' => url("/api/webhooks/erp/{$connection->provider}/{$connection->id}"),
            'webhook_secret' => $connection->settings['webhook_secret'],
        ], 201);
    }

    /**
     * POST /api/erp/lojanarua/connect — ativa o ERP oficial: cria (ou reconecta) a empresa da loja no
     * LojanaRua e começa a sincronizar o catálogo. Opcional: { tax_id: CPF/CNPJ, legal_name }.
     */
    public function connectLojaNaRua(Request $request, LojaNaRuaConnector $connector): JsonResponse
    {
        $store = $this->sellerStore($request);
        $data = $request->validate([
            'tax_id' => ['nullable', 'string', 'regex:/^\D*(\d\D*){11}$|^\D*(\d\D*){14}$/'],
            'legal_name' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $connection = $connector->connect($store, $data['tax_id'] ?? null, $data['legal_name'] ?? null);
        } catch (ErpException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'connection' => $connection->loadCount('logs'),
            'message' => 'LojanaRua ativado. O catálogo do ERP está sendo sincronizado. Na primeira ativação, o convite para entrar no ERP chega no e-mail do dono da loja.',
        ], 201);
    }

    public function sync(Request $request, ErpConnection $connection): JsonResponse
    {
        $this->authorizeOwner($request, $connection);
        SyncErpProducts::dispatch($connection);

        return response()->json(['message' => 'Sincronização iniciada.'], 202);
    }

    public function logs(Request $request, ErpConnection $connection): JsonResponse
    {
        $this->authorizeOwner($request, $connection);

        return response()->json($connection->logs()->latest()->limit(50)->get());
    }

    public function destroy(Request $request, ErpConnection $connection): JsonResponse
    {
        $this->authorizeOwner($request, $connection);
        $connection->delete();

        return response()->json(null, 204);
    }

    private function sellerStore(Request $request): \App\Models\Store
    {
        $store = $request->user()->store;
        abort_if(! $store, 403, 'Crie sua loja antes de conectar um ERP.');

        return $store;
    }

    private function authorizeOwner(Request $request, ErpConnection $connection): void
    {
        Gate::authorize('manage', $connection);
    }
}
