<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orgaos', function (Blueprint $table) {
            $table->unsignedTinyInteger('cor')->default(1);
            $table->unsignedTinyInteger('motivo')->default(0);
        });

        // Até aqui o app calculava os dois pelo id; a mesma conta mantém a aparência de quem já existe.
        foreach (DB::table('orgaos')->pluck('id') as $id) {
            $i = $id - 1;
            DB::table('orgaos')->where('id', $id)->update([
                'cor' => $i % 8 + 1,
                'motivo' => ($i + intdiv($i, 8) * 3) % 8,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('orgaos', fn (Blueprint $table) => $table->dropColumn(['cor', 'motivo']));
    }
};
