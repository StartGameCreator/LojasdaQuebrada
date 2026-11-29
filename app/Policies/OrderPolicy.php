<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    /** Master (desenvolvedor) pode tudo; para os demais, decide o método da policy. */
    public function before(User $user): ?bool
    {
        return $user->isMaster() ? true : null;
    }

    /** Participa do pedido: o comprador ou o dono da loja. */
    public function participate(User $user, Order $order): bool
    {
        return $this->isBuyer($user, $order) || $this->isSeller($user, $order);
    }

    /** Gerencia o pedido como lojista (status, rastreio, nota fiscal). */
    public function manage(User $user, Order $order): bool
    {
        return $this->isSeller($user, $order);
    }

    /** Só o comprador cancela/paga/avalia o próprio pedido. */
    public function buy(User $user, Order $order): bool
    {
        return $this->isBuyer($user, $order);
    }

    private function isBuyer(User $user, Order $order): bool
    {
        return $order->buyer_id === $user->id;
    }

    private function isSeller(User $user, Order $order): bool
    {
        return $user->store !== null && $user->store->id === $order->store_id;
    }
}
