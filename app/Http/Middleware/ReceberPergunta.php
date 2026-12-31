<?php

namespace App\Http\Middleware;

use App\Services\Assistente\Assistente;
use App\Services\Assistente\Limites;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * O que se confere antes de ler a pergunta: se o assistente está ligado, o limite do visitante, o formato e o tamanho.
 * O limite vem primeiro para contar também os envios recusados. RecusarTextoInvalido, que lê o corpo, só roda no fim.
 */
class ReceberPergunta
{
    private const MAXIMO_DE_BYTES = 8 * 1024;

    public function __construct(private readonly Limites $limites, private readonly RecusarTextoInvalido $textoInvalido) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Assistente::ativo(), 404);
        $this->limites->contarPergunta((string) $request->ip());
        abort_unless($request->getContentTypeFormat() === 'json' && ! str_contains((string) $request->header('Content-Type'), '+'), 415, 'Envie a pergunta em JSON.');
        abort_if((int) $request->header('Content-Length') > self::MAXIMO_DE_BYTES || strlen($request->getContent()) > self::MAXIMO_DE_BYTES, 413, 'A pergunta é grande demais.');

        return $this->textoInvalido->handle($request, $next);
    }
}
