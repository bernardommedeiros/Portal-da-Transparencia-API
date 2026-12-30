<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->criarGestor();
        $this->call(DemoSeeder::class);
    }

    private function criarGestor(): void
    {
        $email = config('app.admin.email');

        if (User::where('email', $email)->exists()) {
            return;
        }

        $senha = config('app.admin.password') ?: Str::password(16, symbols: false);

        User::create(['name' => 'Gestor', 'email' => $email, 'password' => $senha]);

        if (! config('app.admin.password')) {
            $this->command?->warn("Usuário {$email} criado com a senha: {$senha}");
        }
    }
}
