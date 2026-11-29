<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nota fiscal do pedido. Pode ser anexada à mão pelo lojista ou emitida via ERP (Bling/Tiny).
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('source')->default('manual');       // manual | erp
            $table->string('status')->default('issued');       // processing | issued | error
            $table->string('number', 20)->nullable();
            $table->string('series', 5)->nullable();
            $table->string('access_key', 44)->nullable();       // chave de acesso (44 dígitos)
            $table->timestamp('issued_at')->nullable();
            $table->string('pdf_path')->nullable();             // disco privado
            $table->string('xml_path')->nullable();
            $table->string('external_id')->nullable();          // id da nota no ERP
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
