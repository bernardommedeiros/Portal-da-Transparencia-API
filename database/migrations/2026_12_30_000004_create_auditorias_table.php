<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('acao', 10);
            $table->string('tipo', 20);
            // Sem chave estrangeira: o histórico continua depois que o registro é excluído.
            $table->unsignedBigInteger('registro_id');
            $table->json('antes')->nullable();
            $table->json('depois')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['tipo', 'registro_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditorias');
    }
};
