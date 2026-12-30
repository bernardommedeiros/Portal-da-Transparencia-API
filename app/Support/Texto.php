<?php

namespace App\Support;

/** Comparação de textos sem diferenciar acentos nem maiúsculas, igual no PHP e no banco. */
final class Texto
{
    private const COM_ACENTO = 'áàâãäéèêëíìîïóòôõöúùûüçñÁÀÂÃÄÉÈÊËÍÌÎÏÓÒÔÕÖÚÙÛÜÇÑ';

    private const SEM_ACENTO = 'aaaaaeeeeiiiiooooouuuucnaaaaaeeeeiiiiooooouuuucn';

    public static function simplificar(string $texto): string
    {
        return strtolower(strtr($texto, array_combine(mb_str_split(self::COM_ACENTO), str_split(self::SEM_ACENTO))));
    }

    /** O mesmo que simplificar(), em SQL. $coluna vem do código, nunca da requisição. */
    public static function colunaSimplificada(string $coluna): string
    {
        return sprintf("LOWER(TRANSLATE(%s, '%s', '%s'))", $coluna, self::COM_ACENTO, self::SEM_ACENTO);
    }

    /**
     * Termo para LIKE em qualquer posição. "%" e "_" digitados valem como texto, não como curinga.
     * Use com ESCAPE '!': a barra invertida confunde o PDO, que perde a conta dos parâmetros no PostgreSQL.
     */
    public static function contendo(string $termo): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $termo).'%';
    }
}
