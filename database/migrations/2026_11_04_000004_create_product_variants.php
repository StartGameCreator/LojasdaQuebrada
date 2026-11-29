<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Variação = combinação de opções (ex.: {"Cor":"Azul","Tamanho":"M"}) com estoque próprio.
        // A coluna se chama "options" (e não "attributes") porque "attributes" é reservado pelo Eloquent.
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->json('options');
            $table->string('sku', 60)->nullable();
            $table->decimal('price', 12, 2)->nullable(); // null = usa o preço do anúncio
            $table->unsignedInteger('stock')->default(0);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['product_id', 'active']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('variant_label')->nullable(); // snapshot, sobrevive à exclusão da variação
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('variant_id');
            $table->dropColumn('variant_label');
        });
        Schema::dropIfExists('product_variants');
    }
};
