<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orgaos', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('fornecedores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('document', 14)->unique()->comment('CPF ou CNPJ sem máscara');
            $table->timestamps();
        });

        Schema::create('despesas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->index()->constrained('orgaos')->restrictOnDelete();
            $table->foreignId('fornecedor_id')->index()->constrained('fornecedores')->restrictOnDelete();
            $table->string('descricao');
            $table->decimal('valor', 15, 2)->index();
            $table->string('comprovante_path')->nullable();
            $table->string('comprovante_mime')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('despesas');
        Schema::dropIfExists('fornecedores');
        Schema::dropIfExists('orgaos');
    }
};
