<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Números e datas em português, iguais aos do app. Não usa a extensão intl, que a imagem de produção pode não ter. */
final class Formato
{
    private const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public static function moeda(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    /** 0.754 vira "75,4%". */
    public static function porcento(float $fracao): string
    {
        return number_format($fracao * 100, 1, ',', '.').'%';
    }

    public static function plural(int $quantos, string $um, string $varios): string
    {
        return number_format($quantos, 0, ',', '.').' '.($quantos === 1 ? $um : $varios);
    }

    /** "2026-04" vira "abril de 2026". */
    public static function mes(string $chave): string
    {
        return self::MESES[(int) substr($chave, 5) - 1].' de '.substr($chave, 0, 4);
    }

    public static function dia(CarbonInterface $data): string
    {
        return $data->day.' de '.self::mes($data->format('Y-m'));
    }

    /** @param list<string> $itens "a", "a e b" ou "a, b e c". */
    public static function lista(array $itens): string
    {
        $ultimo = array_pop($itens);

        return $itens ? implode(', ', $itens)." e {$ultimo}" : (string) $ultimo;
    }

    /** "da Secretaria de Saúde", mas "do Gabinete". */
    public static function comArtigo(string $nome, string $preposicao = ''): string
    {
        // "Procuradoria-Geral" e "Vice-Governadoria" valem pela palavra principal.
        $primeira = preg_split('/[\s-]/u', (string) preg_replace('/^vice-/', '', Texto::simplificar($nome)))[0];
        $feminina = preg_match('/(a|cao|sao|dade|gestao|rede|sede)$/D', $primeira) && ! preg_match('/(programa|sistema)$/D', $primeira);

        return $preposicao.($feminina ? 'a ' : 'o ').$nome;
    }
}
