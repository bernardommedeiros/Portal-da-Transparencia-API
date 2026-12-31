<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\ComprovantesDeExemplo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Throwable;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->criarGestor();
        $this->call(DemoSeeder::class);
        $this->criarComprovantes();
    }

    /** Um armazenamento mal configurado não pode impedir a API de iniciar. */
    private function criarComprovantes(): void
    {
        try {
            app(ComprovantesDeExemplo::class)->criar();
        } catch (Throwable $e) {
            report($e);
            $this->command?->warn('Os comprovantes de exemplo não foram criados. Depois de corrigir, rode: php artisan demo:comprovantes');
        }
    }

    private function criarGestor(): void
    {
        $email = config('app.admin.email');

        if (User::comEmail($email)->exists()) {
            return;
        }

        $senha = config('app.admin.password') ?: Str::password(16, symbols: false);

        User::create(['name' => 'Gestor', 'email' => $email, 'password' => $senha]);

        if (! config('app.admin.password')) {
            $this->command?->warn("Usuário {$email} criado com a senha: {$senha}");
        }
    }
}
