<?php

namespace Database\Factories;

use App\Models\Fornecedor;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Fornecedor> */
class FornecedorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'document' => fake('pt_BR')->unique()->cnpj(false),
        ];
    }
}
