<?php

namespace App\Policies;

use App\Models\ErpConnection;
use App\Models\User;

class ErpConnectionPolicy
{
    /** Master (desenvolvedor) pode tudo; para os demais, decide o método da policy. */
    public function before(User $user): ?bool
    {
        return $user->isMaster() ? true : null;
    }

    /** Só o dono da loja gerencia este registro (editar, apagar, responder…). */
    public function manage(User $user, ErpConnection $connection): bool
    {
        return $user->store?->id === $connection->store_id;
    }
}
