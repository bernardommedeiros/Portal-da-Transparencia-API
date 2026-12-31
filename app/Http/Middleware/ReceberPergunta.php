<?php

namespace App\Http\Middleware;

use App\Services\Assistente\Assistente;
use App\Services\Assistente\Limites;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** O que se confere antes de ler a pergunta: se o assistente está ligado, o formato, o tamanho e o limite do visitante. */
class ReceberPergunta
{
    private const MAXIMO_DE_BYTES = 8 * 1024;

    public function __construct(private readonly Limites $limites) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Assistente::ativo(), 404);
        abort_unless($request->getContentTypeFormat() === 'json' && ! str_contains((string) $request->header('Content-Type'), '+'), 415, 'Envie a pergunta em JSON.');
        abort_if(strlen($request->getContent()) > self::MAXIMO_DE_BYTES, 413, 'A pergunta é grande demais.');

        $this->limites->contarPergunta((string) $request->ip());

        return $next($request);
    }
}
