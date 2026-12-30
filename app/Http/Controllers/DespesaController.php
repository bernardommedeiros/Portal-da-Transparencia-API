<?php

namespace App\Http\Controllers;

use App\Http\Requests\DespesaRequest;
use App\Http\Requests\FiltroDespesaRequest;
use App\Models\Despesa;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class DespesaController extends Controller
{
    public function index(): Collection
    {
        return Despesa::with(['orgao', 'fornecedor'])->latest()->latest('id')->get();
    }

    public function paginated(FiltroDespesaRequest $request): LengthAwarePaginator
    {
        return Despesa::with(['orgao', 'fornecedor'])
            ->filtrar($request->validated())
            ->latest()
            ->latest('id')
            ->paginate($request->porPagina())
            ->withQueryString();
    }

    public function show(Despesa $despesa): Despesa
    {
        return $despesa->load(['orgao', 'fornecedor']);
    }

    public function store(DespesaRequest $request): JsonResponse
    {
        return response()->json(Despesa::create($request->validated())->load(['orgao', 'fornecedor']), 201);
    }

    public function update(DespesaRequest $request, Despesa $despesa): Despesa
    {
        $despesa->update($request->validated());

        return $despesa->load(['orgao', 'fornecedor']);
    }

    public function destroy(Despesa $despesa): Response
    {
        $despesa->delete();

        if ($despesa->comprovante_path) {
            Storage::delete($despesa->comprovante_path);
        }

        return response()->noContent();
    }
}
