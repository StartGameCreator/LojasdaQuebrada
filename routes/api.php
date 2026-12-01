<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BlingOAuthController;
use App\Http\Controllers\Api\ErpConnectionController;
use App\Http\Controllers\Api\ErpWebhookController;
use App\Http\Controllers\Api\GeocodeController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderMessageController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\QuestionController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\Seller;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Middleware\EnsureMaster;
use App\Http\Middleware\EnsureSeller;
use App\Models\Category;
use Illuminate\Support\Facades\Route;

// ---- Público ----
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::get('/categories', fn () => Category::whereNull('parent_id')->with('children')->get());
Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{slug}', [ProductController::class, 'show']);
Route::get('/products/{product}/questions', [QuestionController::class, 'forProduct'])->whereNumber('product');
Route::get('/products/{product}/reviews', [ReviewController::class, 'forProduct'])->whereNumber('product');
Route::get('/stores/{slug}', [StoreController::class, 'show']);

// Buscar um lugar (bairro/cidade) em vez de usar o GPS. Limitado por IP: usa serviço externo de mapas.
Route::get('/geocode', [GeocodeController::class, 'search'])->middleware('throttle:20,1');

// Retorno do Bling após o lojista autorizar o acesso (quem chama é o navegador, sem token).
Route::get('/erp/bling/callback', [BlingOAuthController::class, 'callback']);

// Webhooks de ERP (autenticados por segredo da conexão, não por Sanctum)
Route::post('/webhooks/erp/{provider}/{connection}', [ErpWebhookController::class, 'handle'])
    ->middleware('throttle:120,1');

// Webhook de pagamento (o corpo não é confiável: o controller consulta o provedor)
Route::post('/webhooks/payments/{provider}/{store}', [PaymentWebhookController::class, 'handle'])
    ->middleware('throttle:300,1');

// ---- Autenticado (comprador ou lojista) ----
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Comprador
    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);
    Route::post('/orders/{order}/pay', [PaymentController::class, 'pay']);
    Route::get('/orders/{order}/payment', [PaymentController::class, 'show']);
    Route::post('/orders/{order}/payment/refresh', [PaymentController::class, 'refresh']);
    Route::post('/orders/{order}/reviews', [ReviewController::class, 'store']);
    Route::post('/products/{product}/questions', [QuestionController::class, 'ask'])->whereNumber('product');
    Route::post('/stores/{store}/coupons/validate', [OrderController::class, 'validateCoupon']);

    // Mensagens pós-venda e nota fiscal (a policy 'participate' limita ao comprador e ao dono da loja)
    Route::get('/messages/unread', [OrderMessageController::class, 'unread']);
    Route::get('/orders/{order}/messages', [OrderMessageController::class, 'index']);
    Route::post('/orders/{order}/messages', [OrderMessageController::class, 'store'])->middleware('throttle:30,1');
    Route::get('/orders/{order}/invoice', [InvoiceController::class, 'show']);
    Route::get('/orders/{order}/invoice/{type}', [InvoiceController::class, 'download'])->whereIn('type', ['pdf', 'xml']);

    // Sino de notificações e preferências
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read']);
    Route::put('/me/preferences', [NotificationController::class, 'preferences']);

    // Criar a loja (antes de ter uma) — o POST é multipart por causa do logo
    Route::post('/my-store', [StoreController::class, 'create']);

    // ---- Painel do lojista (exige loja cadastrada) ----
    // Master (desenvolvedor)
    Route::middleware(EnsureMaster::class)->prefix('admin')->group(function () {
        Route::get('/overview', [AdminController::class, 'overview']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::patch('/users/{user}', [AdminController::class, 'updateUser']);
    });

    Route::middleware(EnsureSeller::class)->prefix('seller')->group(function () {
        Route::get('/dashboard', Seller\DashboardController::class);

        // Loja: POST (multipart, com logo) e PUT aceitam atualização
        Route::match(['put', 'post'], '/store', [StoreController::class, 'update']);
        Route::patch('/store/vacation', [StoreController::class, 'vacation']);
        Route::post('/store/geocode', [GeocodeController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/reputation', [StoreController::class, 'reputation']);

        // Etiquetas de envio (10x15 cm): o front imprime; aqui saem os dados e a marca de "impressa"
        Route::post('/orders/labels', [Seller\LabelController::class, 'index']);

        // Relatórios em CSV
        Route::get('/reports/sales', [Seller\ReportController::class, 'sales']);
        Route::get('/reports/products', [Seller\ReportController::class, 'products']);
        Route::get('/reports/financial', [Seller\ReportController::class, 'financial']);

        // Conta de recebimento online
        Route::get('/payment-account', [Seller\PaymentAccountController::class, 'show']);
        Route::put('/payment-account', [Seller\PaymentAccountController::class, 'connect']);
        Route::delete('/payment-account', [Seller\PaymentAccountController::class, 'disconnect']);

        // Anúncios
        Route::get('/products', [Seller\ProductController::class, 'index']);
        Route::post('/products', [Seller\ProductController::class, 'store']);
        Route::patch('/products/bulk-status', [Seller\ProductController::class, 'bulkStatus']);
        Route::get('/products/{product}', [Seller\ProductController::class, 'show']);
        Route::match(['put', 'post'], '/products/{product}', [Seller\ProductController::class, 'update']);
        Route::patch('/products/{product}/quick', [Seller\ProductController::class, 'quick']);
        Route::post('/products/{product}/duplicate', [Seller\ProductController::class, 'duplicate']);
        Route::patch('/products/{product}/images/{image}/cover', [Seller\ProductController::class, 'setCover']);
        Route::delete('/products/{product}', [Seller\ProductController::class, 'destroy']);
        Route::put('/products/{product}/variants', [Seller\VariantController::class, 'sync']);

        // Vendas
        Route::get('/orders', [Seller\OrderController::class, 'index']);
        Route::get('/orders/{order}', [Seller\OrderController::class, 'show']);
        Route::patch('/orders/{order}/status', [Seller\OrderController::class, 'updateStatus']);
        Route::post('/orders/{order}/invoice', [InvoiceController::class, 'store']);
        Route::post('/orders/{order}/invoice/issue', [InvoiceController::class, 'issue']);
        Route::delete('/orders/{order}/invoice', [InvoiceController::class, 'destroy']);

        // Perguntas e avaliações
        Route::get('/questions', [QuestionController::class, 'inbox']);
        Route::put('/questions/{question}/answer', [QuestionController::class, 'answer']);
        Route::delete('/questions/{question}', [QuestionController::class, 'destroy']);
        Route::get('/reviews', [ReviewController::class, 'received']);

        // Cupons
        Route::get('/coupons', [Seller\CouponController::class, 'index']);
        Route::post('/coupons', [Seller\CouponController::class, 'store']);
        Route::put('/coupons/{coupon}', [Seller\CouponController::class, 'update']);
        Route::delete('/coupons/{coupon}', [Seller\CouponController::class, 'destroy']);

        // Integrações ERP
        Route::prefix('erp')->group(function () {
            Route::get('/providers', [ErpConnectionController::class, 'providers']);
            Route::get('/connections', [ErpConnectionController::class, 'index']);
            Route::post('/connections', [ErpConnectionController::class, 'store']);
            Route::post('/lojanarua/connect', [ErpConnectionController::class, 'connectLojaNaRua'])->middleware('throttle:6,1');
            Route::post('/connections/{connection}/sync', [ErpConnectionController::class, 'sync']);
            Route::get('/connections/{connection}/logs', [ErpConnectionController::class, 'logs']);
            Route::delete('/connections/{connection}', [ErpConnectionController::class, 'destroy']);
            Route::get('/bling/authorize', [BlingOAuthController::class, 'url']);
        });
    });
});
