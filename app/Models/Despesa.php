<?php

namespace App\Models;

use Database\Factories\DespesaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Despesa extends Model
{
    /** @use HasFactory<DespesaFactory> */
    use HasFactory;

    /** Fuso em que se decide que dia é hoje; o banco guarda horários em UTC. */
    public const FUSO = 'America/Sao_Paulo';

    protected $fillable = ['orgao_id', 'fornecedor_id', 'descricao', 'valor', 'data_despesa'];

    protected $attributes = ['comprovante_path' => null, 'comprovante_mime' => null];

    protected function casts(): array
    {
        return [
            'orgao_id' => 'integer',
            'fornecedor_id' => 'integer',
            'valor' => 'decimal:2',
            // Sem hora nem fuso no JSON: com eles, o dia 1º viraria o mês anterior no Brasil.
            'data_despesa' => 'date:Y-m-d',
        ];
    }

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    /** Da mais nova para a mais antiga, pela data do gasto; no mesmo dia, a última cadastrada vem antes. */
    public function scopeRecentes(Builder $query): void
    {
        $query->orderByDesc('data_despesa')->orderByDesc('id');
    }

    /** @param array<string, mixed> $filtros */
    public function scopeFiltrar(Builder $query, array $filtros): void
    {
        $query
            ->when($filtros['orgao_id'] ?? null, fn (Builder $q, $id) => $q->where('orgao_id', $id))
            ->when($filtros['fornecedor_id'] ?? null, fn (Builder $q, $id) => $q->where('fornecedor_id', $id))
            ->when(isset($filtros['valor_min']), fn (Builder $q) => $q->where('valor', '>=', $filtros['valor_min']))
            ->when(isset($filtros['valor_max']), fn (Builder $q) => $q->where('valor', '<=', $filtros['valor_max']));
    }
}
