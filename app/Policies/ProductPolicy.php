<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    /** Master (desenvolvedor) pode tudo; para os demais, decide o método da policy. */
    public function before(User $user): ?bool
    {
        return $user->isMaster() ? true : null;
    }

    /** Só o dono da loja gerencia este registro (editar, apagar, responder…). */
    public function manage(User $user, Product $product): bool
    {
        return $user->store?->id === $product->store_id;
    }
}
