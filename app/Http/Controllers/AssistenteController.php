<?php

namespace App\Http\Controllers;

use App\Http\Requests\PerguntaRequest;
use App\Services\Assistente\Assistente;
use Illuminate\Http\JsonResponse;

/** Perguntas em português sobre os gastos. Só consulta, e sempre como visitante. */
class AssistenteController extends Controller
{
    /** @return array{ativo: bool} */
    public function estado(): array
    {
        return ['ativo' => Assistente::ativo()];
    }

    public function perguntar(PerguntaRequest $request, Assistente $assistente): JsonResponse
    {
        return response()->json($assistente->responder($request->pergunta(), $request->consultaAnterior(), (string) $request->ip()));
    }
}
