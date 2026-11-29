<?php

namespace App\Services\Erp\Exceptions;

use RuntimeException;

class ErpException extends RuntimeException
{
    public static function unknownProvider(string $key): self
    {
        return new self("Provider de ERP desconhecido: {$key}");
    }

    public static function requestFailed(string $provider, int $status, string $body): self
    {
        return new self("[{$provider}] requisição falhou ({$status}): ".mb_substr($body, 0, 300));
    }
}
