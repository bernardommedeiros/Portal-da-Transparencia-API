<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltroDespesaRequest;
use App\Http\Resources\FornecedorResource;
use App\Http\Resources\OrgaoResource;
use App\Services\TotaisDeDespesas;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/** Totais das despesas. Todos aceitam os mesmos filtros da lista paginada. */
class DashboardController extends Controller
{
    public function __construct(private readonly TotaisDeDespesas $totais) {}

    /** @return array{total: float, quantidade: int} */
    public function total(FiltroDespesaRequest $request): array
    {
        return $this->totais->geral($request->validated());
    }

    public function totalPorOrgao(FiltroDespesaRequest $request): Collection
    {
        return $this->totais->por('orgao', $request->validated())
            ->map(fn (array $linha) => ['orgao' => new OrgaoResource($linha['quem']), ...Arr::except($linha, 'quem')]);
    }

    public function totalPorFornecedor(FiltroDespesaRequest $request): Collection
    {
        return $this->totais->por('fornecedor', $request->validated())
            ->map(fn (array $linha) => ['fornecedor' => new FornecedorResource($linha['quem']), ...Arr::except($linha, 'quem')]);
    }

    /** Só os meses que tiveram despesa, do mais antigo ao mais novo. */
    public function totalPorMes(FiltroDespesaRequest $request): Collection
    {
        return $this->totais->porMes($request->validated());
    }
}
