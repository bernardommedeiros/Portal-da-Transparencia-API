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
