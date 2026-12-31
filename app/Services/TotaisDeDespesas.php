<?php

namespace App\Services;

use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Orgao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** As somas do portal. Os filtros são os da lista paginada, já validados. */
class TotaisDeDespesas
{
    /**
     * @param  array<string, mixed>  $filtros
     * @return array{total: float, quantidade: int}
     */
    public function geral(array $filtros): array
    {
        return $this->numeros($this->somar($filtros)->toBase()->sole());
    }

    /**
     * Do maior total ao menor.
     *
     * @param  'orgao'|'fornecedor'  $relacao
     * @param  array<string, mixed>  $filtros
     * @return Collection<int, array{quem: Orgao|Fornecedor, total: float, quantidade: int}>
     */
    public function por(string $relacao, array $filtros): Collection
    {
        $chave = "{$relacao}_id";

        return $this->somar($filtros)
            ->addSelect($chave)
            ->with($relacao)
            ->groupBy($chave)
            ->orderByDesc('total')
            ->orderBy($chave)
            ->get()
            ->toBase()
            ->map(fn (Despesa $linha) => ['quem' => $relacao === 'orgao' ? $linha->orgao : $linha->fornecedor, ...$this->numeros($linha)]);
    }

    /**
     * Só os meses que tiveram despesa, do mais antigo ao mais novo.
     *
     * @param  array<string, mixed>  $filtros
     * @return Collection<int, array{mes: string, total: float, quantidade: int}>
     */
    public function porMes(array $filtros): Collection
    {
        return $this->somar($filtros)
            // A data em texto começa por "2026-03" tanto no PostgreSQL quanto no SQLite dos testes.
            ->selectRaw('SUBSTR(CAST(data_despesa AS TEXT), 1, 7) AS mes')
            ->groupBy('mes')
            ->orderBy('mes')
            ->toBase()
            ->get()
            ->map(fn (object $linha) => ['mes' => (string) $linha->mes, ...$this->numeros($linha)]);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return Builder<Despesa>
     */
    private function somar(array $filtros): Builder
    {
        return Despesa::query()
            ->filtrar($filtros)
            ->selectRaw('COALESCE(SUM(valor), 0) AS total')
            ->selectRaw('COUNT(*) AS quantidade');
    }

    /**
     * O app soma os totais, então precisam ser números e não strings decimais.
     *
     * @return array{total: float, quantidade: int}
     */
    private function numeros(object $linha): array
    {
        return ['total' => round((float) $linha->total, 2), 'quantidade' => (int) $linha->quantidade];
    }
}
