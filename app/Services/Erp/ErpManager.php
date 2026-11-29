<?php

namespace App\Services\Erp;

use App\Models\ErpConnection;
use App\Services\Erp\Contracts\ErpProvider;
use App\Services\Erp\Exceptions\ErpException;

/**
 * Ponto único para obter um provider já configurado com as credenciais da loja.
 * Renova tokens automaticamente antes de devolver o provider.
 */
class ErpManager
{
    public function for(ErpConnection $connection): ErpProvider
    {
        $class = config("erp.providers.{$connection->provider}")
            ?? throw ErpException::unknownProvider($connection->provider);

        /** @var ErpProvider $provider */
        $provider = new $class($connection->credentials ?? []);

        if ($renewed = $provider->refreshCredentials()) {
            $connection->update([
                'credentials' => $renewed,
                'token_expires_at' => isset($renewed['expires_at'])
                    ? now()->setTimestamp($renewed['expires_at'])
                    : null,
            ]);
            $provider = new $class($renewed);
        }

        return $provider;
    }

    /** @return list<string> */
    public function availableProviders(): array
    {
        return array_keys(config('erp.providers'));
    }
}
