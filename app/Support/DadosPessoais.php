<?php

namespace App\Support;

/** CPF, e-mail e telefone escritos no meio de um texto livre. */
final class DadosPessoais
{
    private const ENTRE = '[\s.–—-]{0,3}';

    /** Onze dígitos com formato de CPF. A mesma expressão vale no PHP e no PostgreSQL. */
    public const FORMATO_CPF = '(?<![0-9])[0-9]{3}'.self::ENTRE.'[0-9]{3}'.self::ENTRE.'[0-9]{3}'.self::ENTRE.'[0-9]{2}(?![0-9])';

    private const CPF_MASCARADO = '/\*{3}[.\s]?\d{3}[.\s]?\d{3}[-–—\s]?\*{2}/u';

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

    /** Só os válidos: outros números de onze dígitos, como o de um processo, continuam no texto. */
    private static function trocarCpfs(string $texto, callable $troca): string
    {
        return (string) preg_replace_callback('/'.self::FORMATO_CPF.'/u', function (array $m) use ($troca) {
            $digitos = (string) preg_replace('/[^0-9]/', '', $m[0]);

            return Documento::valido($digitos) ? $troca($digitos) : $m[0];
        }, $texto);
    }

    /** "12 2025-2026" tem dez dígitos, mas são anos. */
    private static function saoAnos(string $texto): bool
    {
        return preg_match('/(?:19|20)\d\d[\s-]+(?:19|20)\d\d$/uD', $texto) === 1;
    }
}
