<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('zip', 9)->nullable()->after('address'); // CEP do remetente
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('label_printed_at')->nullable(); // 1ª impressão da etiqueta
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('label_printed_at'));
        Schema::table('stores', fn (Blueprint $t) => $t->dropColumn('zip'));
    }
};
