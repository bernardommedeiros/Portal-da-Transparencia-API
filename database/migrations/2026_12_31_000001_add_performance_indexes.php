<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fornecedores', function (Blueprint $table) {
            $table->index('name', 'fornecedores_name_index');
        });

        Schema::table('despesas', function (Blueprint $table) {
            $table->index(['data_despesa', 'id'], 'despesas_data_id_index');
            $table->index(['valor', 'id'], 'despesas_valor_id_index');
        });

        Schema::table('auditorias', function (Blueprint $table) {
            $table->index(['tipo', 'registro_id', 'id'], 'auditorias_tipo_registro_pk_index');
        });
    }

    public function down(): void
    {
        Schema::table('auditorias', function (Blueprint $table) {
            $table->dropIndex('auditorias_tipo_registro_pk_index');
        });

        Schema::table('despesas', function (Blueprint $table) {
            $table->dropIndex('despesas_valor_id_index');
            $table->dropIndex('despesas_data_id_index');
        });

        Schema::table('fornecedores', function (Blueprint $table) {
            $table->dropIndex('fornecedores_name_index');
        });
    }
};
