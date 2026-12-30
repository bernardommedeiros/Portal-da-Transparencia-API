<?php

namespace App\Models\Concerns;

use App\Support\Texto;
use Illuminate\Database\Eloquent\Builder;

/** Busca por palavras: o registro precisa conter todas, em qualquer ordem e em qualquer campo pesquisado. */
trait Pesquisavel
{
    /** Bem acima do uso real; impede que uma busca enorme vire uma consulta enorme. */
    private const MAXIMO_DE_PALAVRAS = 10;

    /** Acrescenta, com "ou", cada lugar em que uma palavra pode estar. */
    abstract protected function procurarPalavra(Builder $query, string $palavra): void;

    public function scopePesquisar(Builder $query, ?string $busca): void
    {
        $palavras = preg_split('/\s+/u', Texto::simplificar($busca ?? ''), -1, PREG_SPLIT_NO_EMPTY);

        foreach (array_slice(array_unique($palavras), 0, self::MAXIMO_DE_PALAVRAS) as $palavra) {
            $query->where(fn (Builder $q) => $this->procurarPalavra($q, $palavra));
        }
    }

    protected static function ouContem(Builder $query, string $coluna, string $palavra): void
    {
        $query->orWhereRaw(Texto::colunaSimplificada($coluna)." LIKE ? ESCAPE '!'", [Texto::contendo($palavra)]);
    }
}
