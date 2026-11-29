<?php

return [
    // Comissão cobrada do lojista por tipo de anúncio (como Clássico/Premium do Mercado Livre).
    'commission' => [
        'classic' => 0.11,
        'premium' => 0.16,
    ],

    'low_stock_threshold' => 3,

    // Tipos de aviso que, além do sino do app, também são enviados por e-mail (se o usuário não desativou).
    'mail_kinds' => ['order.new', 'order.paid', 'order.status', 'question.new', 'question.answered', 'message.new', 'invoice.issued'],
    'max_images_per_product' => 8,

    // Pedido com pagamento online (Pix/cartão) não pago nesse prazo é cancelado e devolve o estoque.
    'payment_expiry_minutes' => 60,

    // Frontend (links de retorno do checkout, e-mails, OAuth).
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
];
