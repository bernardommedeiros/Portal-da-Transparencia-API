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

    protected $fillable = ['orgao_id', 'fornecedor_id', 'descricao', 'valor'];

    protected $attributes = ['comprovante_path' => null, 'comprovante_mime' => null];

    protected function casts(): array
    {
        return ['orgao_id' => 'integer', 'fornecedor_id' => 'integer', 'valor' => 'decimal:2'];
    }

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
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
