<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ErpConnection;
use App\Services\Erp\ErpManager;
use App\Services\Erp\ProductSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recebe webhooks de ERPs. A autenticação é por segredo na URL/cabeçalho (cada conexão
 * tem o seu), pois os ERPs não usam o token Sanctum da nossa API.
 *
 * URL: POST /api/webhooks/erp/{provider}/{connection}?secret=...
 *  (ou cabeçalho X-Webhook-Secret)
 */
class ErpWebhookController extends Controller
{
    public function handle(
        Request $request,
        string $provider,
        ErpConnection $connection,
        ErpManager $manager,
        ProductSyncService $sync,
    ): JsonResponse {
        abort_unless($connection->provider === $provider, 404);

        $secret = $request->header('X-Webhook-Secret', $request->query('secret'));
        $expected = (string) ($connection->settings['webhook_secret'] ?? '');
        abort_unless(
            $expected !== '' && is_string($secret) && hash_equals($expected, $secret),
            401
        );

        $erp = $manager->for($connection);
        $events = $erp->parseWebhook($request->all());

        foreach ($events as $event) {
            if ($event['type'] === 'stock') {
                // Re-sincroniza produto a produto seria caro; aqui buscamos a página e filtramos
                // apenas quando o ERP não enviar o saldo no webhook. Simples: marca para re-sync.
                \App\Jobs\SyncErpProducts::dispatch($connection)->delay(now()->addSeconds(10));
                break; // um job cobre todos os eventos do lote
            }
        }

        $connection->log('webhook', 'success', count($events).' evento(s) recebido(s)', $request->all());

        // Responder 200 rápido: ERPs reenviam se demorar.
        return response()->json(['received' => count($events)]);
    }
}
