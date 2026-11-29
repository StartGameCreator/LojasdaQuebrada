<?php

namespace App\Services\Payments\Exceptions;

use RuntimeException;

class PaymentException extends RuntimeException
{
    public static function requestFailed(string $provider, int $status, string $body): self
    {
        return new self("[{$provider}] requisição falhou ({$status}): ".mb_substr($body, 0, 300));
    }
}
