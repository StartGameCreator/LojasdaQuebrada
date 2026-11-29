<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tabela padrão das notificações "database" do Laravel (sino dentro do app).
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        if (! Schema::hasColumn('users', 'notify_email')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('notify_email')->default(true); // preferência: receber também por e-mail
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'notify_email')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('notify_email'));
        }
        Schema::dropIfExists('notifications');
    }
};
