<?php

namespace App\Policies;

use App\Models\ProductQuestion;
use App\Models\User;

class ProductQuestionPolicy
{
    /** Master (desenvolvedor) pode tudo; para os demais, decide o método da policy. */
    public function before(User $user): ?bool
    {
        return $user->isMaster() ? true : null;
    }

    /** Só o dono da loja gerencia este registro (editar, apagar, responder…). */
    public function manage(User $user, ProductQuestion $question): bool
    {
        return $user->store?->id === $question->product->store_id;
    }
}
