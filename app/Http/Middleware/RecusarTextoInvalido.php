<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Texto fora do UTF-8 derruba a consulta e a resposta JSON, e o PostgreSQL corta o texto no caractere nulo
 * sem avisar: "Saúde\0x" passaria como nome novo e seria gravado igual a "Saúde".
 */
class RecusarTextoInvalido
{
    public function handle(Request $request, Closure $next): Response
    {
        $dados = $request->all();

        array_walk_recursive($dados, function (mixed $valor) {
            if (is_string($valor) && (str_contains($valor, "\0") || ! mb_check_encoding($valor, 'UTF-8'))) {
                abort(400, 'A requisição contém caracteres inválidos.');
            }
        });

        return $next($request);
    }
}
