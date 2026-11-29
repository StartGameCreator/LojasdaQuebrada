<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\Payments\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Estorna ao comprador o pagamento online de um pedido cancelado. */
class RefundPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public Order $order) {}

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(PaymentService $payments): void
    {
        $payments->refundOrder($this->order);
    }
}
