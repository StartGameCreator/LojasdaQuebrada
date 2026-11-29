<?php

namespace App\Policies;

use App\Models\Coupon;
use App\Models\User;

class CouponPolicy
{
    /** Master (desenvolvedor) pode tudo; para os demais, decide o método da policy. */
    public function before(User $user): ?bool
    {
        return $user->isMaster() ? true : null;
    }

    /** Só o dono da loja gerencia este registro (editar, apagar, responder…). */
    public function manage(User $user, Coupon $coupon): bool
    {
        return $user->store?->id === $coupon->store_id;
    }
}
