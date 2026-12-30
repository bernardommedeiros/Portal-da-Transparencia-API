<?php

namespace App\Http\Controllers;

use App\Models\Despesa;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    public function totalPorOrgao(): Collection
    {
        return $this->totalPor('orgao');
    }

    public function totalPorFornecedor(): Collection
    {
        return $this->totalPor('fornecedor');
    }

    /** Só os meses que tiveram despesa, do mais antigo ao mais novo. */
    public function totalPorMes(): Collection
    {
        return Despesa::query()
            // A data em texto começa por "2026-03" tanto no PostgreSQL quanto no SQLite dos testes.
            ->selectRaw('SUBSTR(CAST(data_despesa AS TEXT), 1, 7) AS mes')
            ->selectRaw('SUM(valor) AS total')
            ->groupBy('mes')
            ->orderBy('mes')
            ->toBase()
            ->get()
            ->map(fn (object $linha) => ['mes' => $linha->mes, 'total' => (float) $linha->total]);
    }

    private function totalPor(string $relacao): Collection
    {
        $chave = "{$relacao}_id";

        return Despesa::query()
            ->select($chave)
            ->selectRaw('SUM(valor) AS total')
            ->with($relacao)
            ->groupBy($chave)
            ->orderByDesc('total')
            ->orderBy($chave)
            ->get()
            // O app soma os totais, então precisam ser números e não strings decimais.
            ->map(fn (Despesa $linha) => [$relacao => $linha->{$relacao}, 'total' => (float) $linha->total])
            ->toBase();
    }
}
