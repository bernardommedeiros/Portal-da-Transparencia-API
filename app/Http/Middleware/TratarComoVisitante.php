<?php

namespace App\Http\Middleware;

use App\Support\Acesso;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** O que o assistente lê vai para um serviço de fora: ele consulta como visitante, mesmo com o token de um gestor. */
class TratarComoVisitante
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->remove('Authorization');
        Acesso::tratarComoVisitante();

        return $next($request);
    }
}
