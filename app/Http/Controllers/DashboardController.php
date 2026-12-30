<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltroDespesaRequest;
use App\Http\Resources\FornecedorResource;
use App\Http\Resources\OrgaoResource;
use App\Models\Despesa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Totais das despesas. Todos aceitam os mesmos filtros da lista paginada. */
class DashboardController extends Controller
{
    /** @return array{total: float, quantidade: int} */
    public function total(FiltroDespesaRequest $request): array
    {
        return $this->numeros($this->somar($request)->toBase()->sole());
    }

    public function totalPorOrgao(FiltroDespesaRequest $request): Collection
    {
        return $this->totalPor('orgao', $request)
            ->map(fn (Despesa $linha) => ['orgao' => new OrgaoResource($linha->orgao), ...$this->numeros($linha)]);
    }

    public function totalPorFornecedor(FiltroDespesaRequest $request): Collection
    {
        return $this->totalPor('fornecedor', $request)
            ->map(fn (Despesa $linha) => ['fornecedor' => new FornecedorResource($linha->fornecedor), ...$this->numeros($linha)]);
    }

    /** Só os meses que tiveram despesa, do mais antigo ao mais novo. */
    public function totalPorMes(FiltroDespesaRequest $request): Collection
    {
        return $this->somar($request)
            // A data em texto começa por "2026-03" tanto no PostgreSQL quanto no SQLite dos testes.
            ->selectRaw('SUBSTR(CAST(data_despesa AS TEXT), 1, 7) AS mes')
            ->groupBy('mes')
            ->orderBy('mes')
            ->toBase()
            ->get()
            ->map(fn (object $linha) => ['mes' => $linha->mes, ...$this->numeros($linha)]);
    }

    /** @return Collection<int, Despesa> */
    private function totalPor(string $relacao, FiltroDespesaRequest $request): Collection
    {
        $chave = "{$relacao}_id";

        return $this->somar($request)
            ->addSelect($chave)
            ->with($relacao)
            ->groupBy($chave)
            ->orderByDesc('total')
            ->orderBy($chave)
            ->get()
            ->toBase();
    }

    /** @return Builder<Despesa> */
    private function somar(FiltroDespesaRequest $request): Builder
    {
        return Despesa::query()
            ->filtrar($request->validated())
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
        return ['total' => (float) $linha->total, 'quantidade' => (int) $linha->quantidade];
    }
}
