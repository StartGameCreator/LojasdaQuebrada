<?php

namespace App\Services\Erp\Contracts;

/**
 * Provider de ERP que sabe cancelar um pedido enviado a ele (libera a reserva de estoque lá).
 * Separado de ErpProvider porque nem todo ERP oferece isso pela API.
 */
interface CancelsOrders
{
    /** Cancela no ERP o pedido do marketplace (pelo id do pedido AQUI). Pedido inexistente lá não é erro. */
    public function cancelOrder(string $marketplaceOrderId): void;
}
