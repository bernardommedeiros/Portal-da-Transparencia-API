<?php

namespace App\Support;

/** Telas do app para onde o assistente pode levar. Só o servidor monta estes links; a IA não os vê. */
final class EnderecoDoApp
{
    public const TODOS = ['orgao' => '/orgaos', 'fornecedor' => '/fornecedores'];

    public static function despesa(int $id): string
    {
        return "/despesas/{$id}";
    }

    /**
     * A tela Despesas com os mesmos filtros da consulta, para a soma dela ser igual à da resposta.
     *
     * @param  array{orgao_id?: int, fornecedor_id?: int, de?: string, ate?: string, busca?: string, min?: float, max?: float, comprovante?: string}  $recorte
     */
    public static function despesas(array $recorte, ?string $ordem = null): string
    {
        $umMes = isset($recorte['de'], $recorte['ate']) && $recorte['de'] === $recorte['ate'];

        $filtros = http_build_query([
            'orgao' => $recorte['orgao_id'] ?? null,
            'fornecedor' => $recorte['fornecedor_id'] ?? null,
            'mes' => $umMes ? $recorte['de'] : null,
            'de' => $umMes ? null : $recorte['de'] ?? null,
            'ate' => $umMes ? null : $recorte['ate'] ?? null,
            'busca' => $recorte['busca'] ?? null,
            'min' => self::numero($recorte['min'] ?? null),
            'max' => self::numero($recorte['max'] ?? null),
            'comprovante' => $recorte['comprovante'] ?? null,
            // "recente" é a ordem em que a tela já abre.
            'ordem' => $ordem === 'recente' ? null : $ordem,
        ]);

        return '/despesas'.($filtros === '' ? '' : "?{$filtros}");
    }

    /** "1000" e "1000.5", sem a notação científica dos valores grandes. */
    private static function numero(?float $valor): ?string
    {
        return $valor === null ? null : rtrim(rtrim(number_format($valor, 2, '.', ''), '0'), '.');
    }
}
