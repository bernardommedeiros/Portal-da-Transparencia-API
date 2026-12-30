<?php

namespace App\Http\Controllers;

use App\Http\Requests\DespesaRequest;
use App\Http\Requests\ListaDespesaRequest;
use App\Http\Resources\DespesaResource;
use App\Models\Despesa;
use App\Services\Comprovantes;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DespesaController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return DespesaResource::collection(Despesa::with(Despesa::RELACOES)->ordenar('recente')->get());
    }

    public function paginated(ListaDespesaRequest $request): LengthAwarePaginator
    {
        return Despesa::with(Despesa::RELACOES)
            ->filtrar($request->validated())
            ->ordenar($request->validated('ordem') ?? 'recente')
            ->paginate($request->porPagina())
            ->withQueryString()
            ->through(fn (Despesa $despesa) => new DespesaResource($despesa));
    }

    public function show(Despesa $despesa): DespesaResource
    {
        return new DespesaResource($despesa->load(Despesa::RELACOES));
    }

    public function store(DespesaRequest $request): JsonResponse
    {
        return DespesaResource::make(Despesa::create($request->validated())->load(Despesa::RELACOES))
            ->response()
            ->setStatusCode(201);
    }

    public function update(DespesaRequest $request, Despesa $despesa): DespesaResource
    {
        $despesa->update($request->validated());

        return new DespesaResource($despesa->load(Despesa::RELACOES));
    }

    public function destroy(Despesa $despesa, Comprovantes $comprovantes): Response
    {
        $comprovantes->excluirDespesa($despesa);

        return response()->noContent();
    }
}
