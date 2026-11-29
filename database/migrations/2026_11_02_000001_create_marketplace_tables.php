<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Idempotente: não falha se o banco já tiver essas colunas (ex.: correção manual anterior).
        if (! Schema::hasColumn('users', 'role')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('role')->default('buyer')->after('email')); // buyer | seller | master
        }
        if (! Schema::hasColumn('users', 'phone')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('phone', 30)->nullable());
        }

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('logo_path')->nullable();

            // Localização (diferencial "local")
            $table->string('city');
            $table->string('state', 2);
            $table->string('neighborhood')->nullable();
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();

            // Entrega local
            $table->boolean('offers_pickup')->default(true);
            $table->boolean('offers_local_delivery')->default(false);
            $table->unsignedSmallInteger('local_delivery_radius_km')->default(5);
            $table->decimal('local_delivery_fee', 8, 2)->default(0);

            $table->timestamps();
            $table->index(['city', 'state']);
            $table->index(['lat', 'lng']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2);
            $table->unsignedInteger('stock')->default(0);
            $table->string('sku')->nullable();
            $table->string('condition')->default('new'); // new | used
            $table->string('status')->default('active'); // active | paused

            // Origem em ERP (null = cadastrado manualmente)
            $table->string('external_source')->nullable(); // bling | tiny
            $table->string('external_id')->nullable();
            $table->unique(['store_id', 'external_source', 'external_id']);

            $table->timestamps();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users');
            $table->foreignId('store_id')->constrained();
            $table->string('status')->default('pending');
            $table->string('delivery_method'); // pickup | local_delivery
            $table->decimal('subtotal', 12, 2);
            $table->decimal('shipping_fee', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->json('delivery_address')->nullable();
            $table->string('external_id')->nullable(); // id do pedido no ERP
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('title'); // snapshot
            $table->decimal('unit_price', 12, 2);
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });

        Schema::create('erp_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('provider'); // bling | tiny
            $table->text('credentials'); // criptografado (cast encrypted:array)
            $table->json('settings')->nullable(); // webhook_secret, flags de sync etc.
            $table->string('status')->default('active'); // active | error | disabled
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'provider']);
        });

        Schema::create('erp_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('erp_connection_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // products | stock | order | webhook
            $table->string('status'); // success | error
            $table->text('message')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_sync_logs');
        Schema::dropIfExists('erp_connections');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('stores');
        foreach (['role', 'phone'] as $col) {
            if (Schema::hasColumn('users', $col)) {
                Schema::table('users', fn (Blueprint $t) => $t->dropColumn($col));
            }
        }
    }
};
