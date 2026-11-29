<?php

namespace App\Services\Payments\Contracts;

use App\Models\Order;
use App\Models\Payment;

interface PaymentGateway
{
    public function key(): string;

    /**
     * Confere se as credenciais são válidas (usado ao conectar a conta).
     *
     * @return array{account_id: mixed, nickname: mixed}
     */
    public function verifyCredentials(): array;

    /** Gera cobrança Pix (QR + copia e cola). */
    public function createPix(Order $order, string $payerEmail, string $notificationUrl): Payment;

    /** Gera link de checkout (cartão, boleto etc.) hospedado pelo provedor. */
    public function createCheckout(Order $order, string $payerEmail, string $notificationUrl, string $backUrl): Payment;

    /**
     * Consulta um pagamento no provedor (fonte da verdade; o webhook só avisa que algo mudou).
     *
     * @return array{external_id: string, status: string, order_id: ?int, amount: float, raw: array}
     */
    public function fetch(string $externalId): array;

    /** Estorna um pagamento aprovado (total). */
    public function refund(Payment $payment): void;
}
