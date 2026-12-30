<?php

namespace Database\Factories;

use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Orgao;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Despesa> */
class DespesaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'orgao_id' => Orgao::factory(),
            'fornecedor_id' => Fornecedor::factory(),
            'descricao' => 'Compra '.fake()->numerify('####'),
            'valor' => fake()->randomFloat(2, 1, 50000),
            'data_despesa' => today(Despesa::FUSO)->toDateString(),
        ];
    }
}
