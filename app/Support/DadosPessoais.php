<?php

namespace App\Support;

/** CPF, e-mail e telefone escritos no meio de um texto livre. */
final class DadosPessoais
{
    /** Onze dígitos, com até três sinais, espaços ou caracteres invisíveis entre um e outro. */
    private const ONZE_DIGITOS = '/(?<!\p{Nd})(?=(\p{Nd}(?:[^\p{L}\p{N}]{0,3}\p{Nd}){10})(?!\p{Nd}))/u';

    /** A divisão comum do CPF. As outras só contam quando não atravessam outro número conhecido. */
    private const TRES_TRES_TRES_DOIS = '/^\p{Nd}{3}[^\p{Nd}]*\p{Nd}{3}[^\p{Nd}]*\p{Nd}{3}[^\p{Nd}]*\p{Nd}{2}$/uD';

    /** CNPJ, data, mês, valor e ano: juntos, os dígitos deles podem formar um CPF válido por acaso. */
    private const OUTROS_NUMEROS = '~(?<![\d.,/-])(?:[0-9A-Z]{2}\.?[0-9A-Z]{3}\.?[0-9A-Z]{3}/[0-9A-Z]{4}-?\d{2}|\d{14}|(?:0?[1-9]|[12]\d|3[01])/(?:0?[1-9]|1[0-2])/(?:\d{4}|\d{2})|(?:0?[1-9]|1[0-2])/(?:19|20)\d\d|(?:19|20)\d\d-\d{2}(?:-\d{2})?|\d{1,3}(?:\.\d{3})*,\d{2}|(?:19|20)\d\d)(?!\d|[.,/-]\d)~u';

    private const CPF_MASCARADO = '/\*{3}[^\p{L}\p{N}]{0,3}\d{3}[^\p{L}\p{N}]{0,3}\d{3}[^\p{L}\p{N}]{0,3}\*{2}/u';

    private const EMAIL = '/[\w.+-]+@[\w-]+\.[\w.-]+/u';

    /** Não começa no meio de um CNPJ, de uma data ou de um valor. */
    private const TELEFONE = '/(?<!\d)(?<!\d[.\/-])(?:\+?55[\s-]?)?(?:\(0?[1-9]\d\)\s?|0?[1-9][1-9][\s-]?)(?:9[\s-]?\d{4}|[2-5]\d{3})[\s-]?\d{4}(?![\d\/])/u';

    /** Pega também o CPF com dígito errado, que ainda pode identificar alguém. */
    private const CPF_PROVAVEL = '/(?<!\d)(?<!\d[.\/-])\d{3}[.\s]?\d{3}[.\s]?\d{3}\s?[-–—\s]?\s?\d{2}(?![.\/-]?\d)/u';

    /** Para texto que sai do portal: troca tudo por um aviso como "[CPF retirado]". */
    public static function esconder(string $texto): string
    {
        // Caracteres invisíveis entre os dígitos fariam o número passar.
        $texto = (string) preg_replace('/\p{Cf}/u', '', $texto);
        $texto = self::trocarCpfs($texto, fn () => '[CPF retirado]');

        return (string) preg_replace_callback_array([
            self::CPF_MASCARADO => fn () => '[CPF retirado]',
            self::EMAIL => fn () => '[e-mail retirado]',
            self::TELEFONE => fn (array $m) => self::saoAnos($m[0]) ? $m[0] : '[telefone retirado]',
            self::CPF_PROVAVEL => fn (array $m) => self::saoAnos($m[0]) ? $m[0] : '[CPF retirado]',
        ], $texto);
    }

    /** Para a consulta pública: o CPF aparece como no documento do fornecedor, "***.456.789-**". */
    public static function mascararCpf(string $texto): string
    {
        return self::trocarCpfs($texto, Documento::esconderCpf(...));
    }

    /** Para a busca pública: sem os dígitos que mascararCpf esconde, nem os do meio. */
    public static function semCpf(string $texto): string
    {
        return self::trocarCpfs($texto, fn () => ' ');
    }

    /** Só os válidos: outros números de onze dígitos, como o de um processo, continuam no texto. */
    private static function trocarCpfs(string $texto, callable $troca): string
    {
        // A busca avança dígito a dígito: em "10 529.982.247-25", o CPF não começa no primeiro número.
        if (! preg_match_all(self::ONZE_DIGITOS, $texto, $achados, PREG_OFFSET_CAPTURE)) {
            return $texto;
        }

        preg_match_all(self::OUTROS_NUMEROS, $texto, $outros, PREG_OFFSET_CAPTURE);
        $limpo = '';
        $fim = 0;

        foreach ($achados[1] as [$trecho, $inicio]) {
            $digitos = self::digitos($trecho);

            if ($inicio < $fim || ! Documento::valido($digitos) || self::eOutroNumero($texto, $trecho, $inicio, $outros[0])) {
                continue;
            }

            $limpo .= substr($texto, $fim, $inicio - $fim).$troca($digitos);
            $fim = $inicio + strlen($trecho);
        }

        return $limpo.substr($texto, $fim);
    }

    /** @param list<array{string, int}> $outros */
    private static function eOutroNumero(string $texto, string $trecho, int $inicio, array $outros): bool
    {
        if (preg_match(self::TRES_TRES_TRES_DOIS, $trecho)) {
            // "R$ 529.982.247,25" é um valor.
            return preg_match('/R\$\s*$/uD', substr($texto, 0, $inicio)) === 1 && preg_match('/,\d\d$/D', $trecho) === 1;
        }

        // "872, 4182, 6728" é uma lista de números.
        if (preg_match('/\d{2},\s+\d/u', $trecho)) {
            return true;
        }

        foreach ($outros as [$numero, $posicao]) {
            if ($posicao < $inicio + strlen($trecho) && $inicio < $posicao + strlen($numero)) {
                return true;
            }
        }

        return false;
    }

    /** Só os dígitos, com os de outros alfabetos ("５" ou "٥") trocados pelos comuns. */
    private static function digitos(string $texto): string
    {
        preg_match_all('/\p{Nd}/u', $texto, $achados);

        return implode('', array_map(function (string $digito): string {
            if (strlen($digito) === 1) {
                return $digito;
            }

            // No Unicode, os dez dígitos de cada alfabeto são vizinhos e vão do 0 ao 9.
            $codigo = mb_ord($digito);
            for ($antes = 0; preg_match('/\p{Nd}/u', mb_chr($codigo - $antes - 1)); $antes++);

            return (string) ($antes % 10);
        }, $achados[0]));
    }

    /** "12 2025-2026" tem dez dígitos, mas são anos. */
    private static function saoAnos(string $texto): bool
    {
        return preg_match('/(?:19|20)\d\d[\s-]+(?:19|20)\d\d$/uD', $texto) === 1;
    }
}
