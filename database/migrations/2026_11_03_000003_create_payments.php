<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Conta de recebimento do lojista (o dinheiro cai direto na conta dele).
        Schema::create('store_payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('provider'); // mercadopago
            $table->text('credentials'); // encrypted:array → ['access_token' => ...]
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['store_id', 'provider']);
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->boolean('accepts_pay_on_pickup')->default(true); // pagar na retirada/entrega
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_method')->default('on_pickup'); // pix | card | on_pickup
            $table->timestamp('expires_at')->nullable(); // pedido online não pago expira
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('method'); // pix | card
            $table->string('status')->default('pending'); // pending | approved | rejected | cancelled | refunded
            $table->string('external_id')->nullable()->index();
            $table->decimal('amount', 12, 2);
            $table->text('pix_copy_paste')->nullable();
            $table->longText('pix_qr_base64')->nullable();
            $table->text('checkout_url')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['payment_method', 'expires_at']));
        Schema::table('stores', fn (Blueprint $t) => $t->dropColumn('accepts_pay_on_pickup'));
        Schema::dropIfExists('store_payment_accounts');
    }
};
