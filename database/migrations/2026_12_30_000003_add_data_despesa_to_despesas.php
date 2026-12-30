<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('despesas', function (Blueprint $table) {
            $table->date('data_despesa')->nullable()->index()->comment('Dia em que o gasto aconteceu');
        });

        // Quem já existe herda o dia do cadastro, no fuso de Brasília: é a data que o app mostrava até aqui.
        DB::table('despesas')->select('id', 'created_at')->chunkById(500, function ($despesas) {
            foreach ($despesas as $despesa) {
                DB::table('despesas')->where('id', $despesa->id)->update([
                    'data_despesa' => Carbon::parse($despesa->created_at ?? 'now', 'UTC')
                        ->setTimezone('America/Sao_Paulo')
                        ->toDateString(),
                ]);
            }
        });

        Schema::table('despesas', function (Blueprint $table) {
            $table->date('data_despesa')->nullable(false)->comment('Dia em que o gasto aconteceu')->change();
        });
    }

    public function down(): void
    {
        Schema::table('despesas', function (Blueprint $table) {
            $table->dropIndex(['data_despesa']);
            $table->dropColumn('data_despesa');
        });
    }
};
