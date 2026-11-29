<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->boolean('vacation_mode')->default(false);       // pausa a loja inteira
            $table->string('whatsapp', 20)->nullable();
            $table->unsignedSmallInteger('handling_time_hours')->default(24); // prazo de preparo
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('promo_price', 12, 2)->nullable();
            $table->timestamp('promo_ends_at')->nullable();
            $table->string('listing_type')->default('classic'); // classic | premium (comissões diferentes)
            $table->unsignedInteger('sold_count')->default(0);
            $table->unsignedInteger('views_count')->default(0);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('type'); // percent | fixed
            $table->decimal('value', 10, 2);
            $table->decimal('min_order', 10, 2)->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['store_id', 'code']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('commission', 12, 2)->default(0);   // comissão do marketplace
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('carrier')->nullable();
            $table->string('tracking_code')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('cancel_reason')->nullable();
        });

        Schema::create('product_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('question', 500);
            $table->text('answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'answered_at']);
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating'); // 1..5
            $table->string('comment', 1000)->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('product_questions');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn(['discount', 'commission', 'carrier', 'tracking_code', 'shipped_at', 'delivered_at', 'cancel_reason']);
        });
        Schema::dropIfExists('coupons');
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['promo_price', 'promo_ends_at', 'listing_type', 'sold_count', 'views_count']));
        Schema::table('stores', fn (Blueprint $t) => $t->dropColumn(['vacation_mode', 'whatsapp', 'handling_time_hours']));
    }
};
