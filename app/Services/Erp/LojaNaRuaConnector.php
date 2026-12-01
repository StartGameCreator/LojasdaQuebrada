<?php

namespace App\Services\Erp;

use App\Jobs\SyncErpProducts;
use App\Models\ErpConnection;
use App\Models\Store;
use App\Services\Erp\Exceptions\ErpException;
use App\Services\Erp\Providers\LojaNaRuaProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Ativa o ERP LojanaRua para uma loja: pede ao ERP que crie (ou reconecte) a empresa da loja,
 * guarda o token técnico devolvido e dispara a primeira sincronização do catálogo.
 * A chave de provisionamento fica só no servidor; o lojista nunca vê token nem chave.
 */
class LojaNaRuaConnector
{
    public function connect(Store $store, ?string $taxId = null, ?string $legalName = null): ErpConnection
    {
        $key = (string) config('erp.lojanarua.provision_key');
        if (strlen($key) < 32) {
            throw new ErpException('Integração com o LojanaRua não configurada no servidor (LOJANARUA_PROVISION_KEY).');
        }
        $store->loadMissing('owner');

        $connection = ErpConnection::firstOrNew(['store_id' => $store->id, 'provider' => LojaNaRuaProvider::KEY]);
        $settings = $connection->settings ?? [];
        $settings['webhook_secret'] ??= Str::random(40);
        $connection->fill(['settings' => $settings, 'status' => $connection->exists ? $connection->status : 'pending']);
        $connection->credentials ??= [];
        $connection->save();

        $response = Http::baseUrl(LojaNaRuaProvider::baseUrl())
            ->acceptJson()->timeout(30)
            ->withHeaders(['X-Marketplace-Key' => $key])
            ->post('/marketplace/provision', array_filter([
                'store_ref' => (string) $store->id,
                'store_name' => $store->name,
                'legal_name' => $legalName,
                'tax_id' => $taxId ? preg_replace('/\D/', '', $taxId) : null,
                'owner_name' => $store->owner->name,
                'owner_email' => $store->owner->email,
                'webhook_url' => url("/api/webhooks/erp/lojanarua/{$connection->id}").'?secret='.$settings['webhook_secret'],
            ], fn ($v) => $v !== null && $v !== ''));

        if ($response->failed()) {
            $message = $response->json('error.message') ?? 'falha ao falar com o ERP';
            $details = collect((array) $response->json('error.details'))->flatten()->implode(' ');
            $connection->update(['status' => 'error']);
            $connection->log('connect', 'error', trim("{$message} {$details}"));
            throw new ErpException(trim("Não foi possível ativar o LojanaRua: {$message} {$details}"));
        }

        $data = $response->json('data');
        $connection->update([
            'credentials' => ['token' => $data['token'], 'tenant_id' => $data['tenant_id']],
            'status' => 'active',
        ]);
        $connection->log('connect', 'success', $data['created'] ? 'Empresa criada no LojanaRua' : 'Loja reconectada ao LojanaRua', [
            'tenant_id' => $data['tenant_id'], 'owner_invited' => $data['owner_invited'],
        ]);

        SyncErpProducts::dispatch($connection);

        return $connection;
    }
}
