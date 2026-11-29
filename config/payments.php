<?php

use App\Services\Payments\MercadoPagoGateway;

return [
    // Novo gateway: implemente PaymentGateway e registre aqui.
    'gateways' => [
        'mercadopago' => MercadoPagoGateway::class,
    ],

    'mercadopago' => [
        'base_url' => env('MERCADOPAGO_BASE_URL', 'https://api.mercadopago.com'),
    ],

    // URL pública do backend (para os provedores chamarem o webhook). Em dev use um túnel (ngrok/cloudflared).
    'webhook_base_url' => env('PAYMENT_WEBHOOK_BASE_URL', env('APP_URL')),
];
