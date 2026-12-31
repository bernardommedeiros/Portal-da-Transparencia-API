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
        $contem = fn (Builder $q) => $q->orWhereRaw(Texto::colunaSimplificada($coluna)." LIKE ? ESCAPE '!'", [Texto::contendo($palavra)]);

        // Sem login, o CPF escrito no texto fica fora da busca: testar número por número revelaria os dígitos.
        // Quem reconhece o CPF é a mesma função que o esconde na resposta; uma regra à parte no banco deixaria brechas.
        if (preg_match('/\p{N}/u', $palavra) && ! Acesso::gestor()) {
            $ids = $contem($query->getModel()->newQuery())
                ->pluck($coluna, 'id')
                ->filter(fn (string $texto) => str_contains(Texto::simplificar(DadosPessoais::semCpf($texto)), $palavra))
                ->keys();

            $query->orWhereIntegerInRaw('id', $ids->all());

            return;
        }

        $contem($query);
    }
}
