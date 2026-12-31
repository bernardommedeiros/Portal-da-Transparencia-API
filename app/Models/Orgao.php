<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\Pesquisavel;
use Database\Factories\OrgaoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;

/**
 * @property int|null $cor
 * @property int|null $motivo
 */
class Orgao extends Model
{
    /** @use HasFactory<OrgaoFactory> */
    use Auditavel, HasFactory, Pesquisavel;

    protected $table = 'orgaos';

    /** Quantas cores e formas o app sabe desenhar. As cores vão de 1 a 8; as formas, de 0 a 7. */
    public const CORES = 8;

    public const MOTIVOS = 8;

    protected $fillable = ['name', 'cor', 'motivo'];

    protected $casts = ['cor' => 'integer', 'motivo' => 'integer'];

    protected static function booted(): void
    {
        static::saving(function (Orgao $orgao) {
            if ($orgao->cor === null) {
                $contagem = self::query()
                    ->whereNotNull('cor')
                    ->selectRaw('cor, COUNT(*) as total')
                    ->groupBy('cor')
                    ->pluck('total', 'cor')
                    ->map(fn ($total) => (int) $total)
                    ->all();
                $orgao->cor = self::menosUsadoPorContagem(range(1, self::CORES), $contagem);
            }

            if ($orgao->motivo === null || $orgao->isDirty('cor')) {
                $orgao->sortearMotivo();
            }
        });
    }

    /** Sorteia uma forma livre nesta cor. Só repete quando as oito já estão em uso. */
    private function sortearMotivo(): void
    {
        $usados = self::query()->whereKeyNot($this->id ?? 0)->where('cor', $this->cor)->whereNotNull('motivo')->pluck('motivo')->all();

        if ($this->motivo === null || in_array($this->motivo, $usados, true)) {
            $this->motivo = self::menosUsadoPorContagem(range(0, self::MOTIVOS - 1), array_count_values($usados));
        }
    }

    /**
     * @param  list<int>  $opcoes
     * @param  array<int, int>  $contagem
     */
    private static function menosUsadoPorContagem(array $opcoes, array $contagem): int
    {
        $usos = array_replace(array_fill_keys($opcoes, 0), $contagem);

        return Arr::random(array_keys($usos, min($usos), true));
    }

    protected function procurarPalavra(Builder $query, string $palavra): void
    {
        self::ouContem($query, 'name', $palavra);
    }

    /** @return HasMany<Despesa, $this> */
    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class);
    }
}
