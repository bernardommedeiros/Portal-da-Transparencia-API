<?php

namespace Database\Factories;

use App\Models\Orgao;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Orgao> */
class OrgaoFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => 'Secretaria '.fake()->unique()->numerify('####')];
    }
}
