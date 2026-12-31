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

    /** Quem chama passa a ser visitante até o fim da requisição, mesmo com um token válido. */
    public static function tratarComoVisitante(): void
    {
        request()->attributes->set(self::CHAVE, false);
    }

    /** Nome ou descrição como quem consulta pode ver: sem login, o CPF escrito no texto aparece mascarado. */
    public static function texto(string $texto): string
    {
        return self::gestor() ? $texto : DadosPessoais::mascararCpf($texto);
    }
}
