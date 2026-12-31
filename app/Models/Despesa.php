<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\Pesquisavel;
use Database\Factories\DespesaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $data_despesa
 * @property Orgao $orgao
 * @property Fornecedor $fornecedor
 */
class Despesa extends Model
{
    /** @use HasFactory<DespesaFactory> */
    use Auditavel, HasFactory, Pesquisavel;

    /** Fuso em que se decide que dia é hoje; o banco guarda horários em UTC. */
    public const FUSO = 'America/Sao_Paulo';

    public const RELACOES = ['orgao', 'fornecedor'];

    public const ORDENS = ['recente', 'antiga', 'maior', 'menor'];

    protected $fillable = ['orgao_id', 'fornecedor_id', 'descricao', 'valor', 'data_despesa'];

    protected $attributes = ['comprovante_path' => null, 'comprovante_mime' => null];

    protected function casts(): array
    {
        return [
            'orgao_id' => 'integer',
            'fornecedor_id' => 'integer',
            'valor' => 'decimal:2',
            'data_despesa' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Orgao, $this> */
    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    /** @return BelongsTo<Fornecedor, $this> */
    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    protected function procurarPalavra(Builder $query, string $palavra): void
    {
        self::ouContem($query, 'descricao', $palavra);

        $query
            ->orWhereIn('orgao_id', Orgao::query()->pesquisar($palavra)->select('id'))
            ->orWhereIn('fornecedor_id', Fornecedor::query()->pesquisar($palavra)->select('id'));
    }

    /** Pela data do gasto ou pelo valor. O id desempata, para a mesma despesa não aparecer em duas páginas. */
    public function scopeOrdenar(Builder $query, string $ordem): void
    {
        [$coluna, $direcao] = match ($ordem) {
            'antiga' => ['data_despesa', 'asc'],
            'maior' => ['valor', 'desc'],
            'menor' => ['valor', 'asc'],
            default => ['data_despesa', 'desc'],
        };

        $query->orderBy($coluna, $direcao)->orderBy('id', $direcao);
    }

    /**
     * @param  Builder<self>  $query
     * @param  array<string, mixed>  $filtros
     */
    public function scopeFiltrar(Builder $query, array $filtros): void
    {
        $query
            ->pesquisar($filtros['search'] ?? null)
            ->when($filtros['orgao_id'] ?? null, fn (Builder $q, $id) => $q->where('orgao_id', $id))
            ->when($filtros['fornecedor_id'] ?? null, fn (Builder $q, $id) => $q->where('fornecedor_id', $id))
            ->when(isset($filtros['valor_min']), fn (Builder $q) => $q->where('valor', '>=', $filtros['valor_min']))
            ->when(isset($filtros['valor_max']), fn (Builder $q) => $q->where('valor', '<=', $filtros['valor_max']))
            ->when($filtros['data_inicio'] ?? null, fn (Builder $q, $dia) => $q->where('data_despesa', '>=', $dia))
            ->when($filtros['data_fim'] ?? null, fn (Builder $q, $dia) => $q->where('data_despesa', '<=', $dia))
            ->when($filtros['comprovante'] ?? null, fn (Builder $q, $tem) => $q->whereNull('comprovante_path', not: $tem === 'sim'));
    }
}
