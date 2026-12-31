<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

/** Diz se quem consulta tem login, também nas rotas públicas, que não exigem token. */
final class Acesso
{
    private const CHAVE = 'acesso.gestor';

    /** A resposta fica guardada na requisição: sem isso, cada fornecedor da lista conferiria o token de novo. */
    public static function gestor(): bool
    {
        $guardado = request()->attributes;

        if (! $guardado->has(self::CHAVE)) {
            $guardado->set(self::CHAVE, Auth::guard('sanctum')->check());
        }

        return $guardado->getBoolean(self::CHAVE);
    }
}
