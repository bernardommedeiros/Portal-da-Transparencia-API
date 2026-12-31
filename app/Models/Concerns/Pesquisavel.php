<?php

namespace App\Models\Concerns;

use App\Support\Acesso;
use App\Support\DadosPessoais;
use App\Support\Texto;
use Illuminate\Database\Eloquent\Builder;

/** Busca por palavras: o registro precisa conter todas, em qualquer ordem e em qualquer campo pesquisado. */
trait Pesquisavel
{
    /** Bem acima do uso real; impede que uma busca enorme vire uma consulta enorme. */
    public const MAXIMO_DE_PALAVRAS = 10;

    /** Acrescenta, com "ou", cada lugar em que uma palavra pode estar. */
    abstract protected function procurarPalavra(Builder $query, string $palavra): void;

    public function scopePesquisar(Builder $query, ?string $busca): void
    {
        $palavras = preg_split('/\s+/u', Texto::simplificar($busca ?? ''), -1, PREG_SPLIT_NO_EMPTY);

        foreach (array_slice(array_unique($palavras), 0, self::MAXIMO_DE_PALAVRAS) as $palavra) {
            $query->where(fn (Builder $q) => $this->procurarPalavra($q, $palavra));
        }
    }

    /**
     * Só pelo nome, já simplificado: nada de documento nem de outros campos.
     *
     * @param  list<string>  $palavras
     */
    public function scopeComNome(Builder $query, array $palavras): void
    {
        foreach (array_slice($palavras, 0, self::MAXIMO_DE_PALAVRAS) as $palavra) {
            $query->where(fn (Builder $q) => self::ouContem($q, 'name', $palavra));
        }
    }

    protected static function ouContem(Builder $query, string $coluna, string $palavra): void
    {
        // Sem login, o CPF escrito no texto fica fora da busca: testar número por número revelaria os dígitos.
        if (preg_match('/\d/', $palavra) && ! Acesso::gestor()) {
            $query->orWhereRaw(
                Texto::colunaSimplificada("REGEXP_REPLACE({$coluna}, ?, ' ', 'g')")." LIKE ? ESCAPE '!'",
                [DadosPessoais::FORMATO_CPF, Texto::contendo($palavra)],
            );

            return;
        }

        $query->orWhereRaw(Texto::colunaSimplificada($coluna)." LIKE ? ESCAPE '!'", [Texto::contendo($palavra)]);
    }
}
