<?php

namespace App\Services\Assistente;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** O assistente não pôde responder. É uma situação prevista e leva só o código do contrato, nunca o motivo do provedor. */
class Falha extends RuntimeException implements ShouldntReport
{
    private const RESPOSTAS = [
        'limite_visitante' => [429, 'Você fez muitas perguntas seguidas. Espere um minuto e tente de novo.'],
        'limite_visitante_dia' => [429, 'Você chegou ao limite de perguntas de hoje. Volte amanhã.'],
        'cota_minuto' => [429, 'Muitas pessoas estão usando o assistente agora. Tente de novo em instantes.'],
        'cota_dia' => [429, 'O assistente chegou ao limite de perguntas de hoje. As sugestões continuam funcionando.'],
        'ocupado' => [503, 'O assistente está atendendo outras pessoas. Tente de novo em instantes.'],
        'indisponivel' => [503, 'O assistente não conseguiu responder agora. Tente de novo em instantes.'],
    ];

    /** @param key-of<self::RESPOSTAS> $codigo */
    public function __construct(public readonly string $codigo)
    {
        parent::__construct($codigo);
    }

    public function render(): JsonResponse
    {
        [$status, $mensagem] = self::RESPOSTAS[$this->codigo];

        return response()->json(['message' => $mensagem, 'codigo' => $this->codigo], $status);
    }
}
