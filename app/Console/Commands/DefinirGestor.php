<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('gestor:definir {email} {--nome=Gestor : Usado só ao criar}')]
#[Description('Cria um gestor ou redefine a senha dele, encerrando as sessões abertas')]
class DefinirGestor extends Command
{
    public function handle(): int
    {
        $email = $this->argument('email');
        // Digitada, e não passada como argumento, para não ficar no histórico do terminal.
        $digitada = $this->secret('Senha (vazio para gerar uma)');
        $senha = $digitada ?: Str::password(16, symbols: false);

        $validacao = Validator::make(['email' => $email, 'password' => $senha], [
            'email' => ['email', 'max:255'],
            'password' => [
                'min:'.User::SENHA_MINIMA, 'max:72',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('A senha não pode passar de 72 bytes.');
                    }
                },
            ],
        ]);

        if ($validacao->fails()) {
            $this->error($validacao->errors()->first());

            return self::FAILURE;
        }

        $user = User::comEmail($email)->first() ?? new User(['name' => $this->option('nome'), 'email' => $email]);

        DB::transaction(function () use ($user, $senha) {
            $user->fill(['password' => $senha])->save();
            $user->tokens()->delete();
        });

        $this->info($user->wasRecentlyCreated ? "Gestor {$user->email} criado." : "Senha de {$user->email} redefinida.");

        if (! $digitada) {
            $this->line("Senha: {$senha}");
        }

        return self::SUCCESS;
    }
}
