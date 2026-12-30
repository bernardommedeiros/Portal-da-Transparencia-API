<?php

namespace App\Http\Controllers;

use App\Http\Requests\BuscaRequest;
use App\Http\Requests\OrgaoRequest;
use App\Http\Resources\OrgaoResource;
use App\Models\Orgao;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class OrgaoController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return OrgaoResource::collection(Orgao::orderBy('name')->orderBy('id')->get());
    }

    public function paginated(BuscaRequest $request): LengthAwarePaginator
    {
        return Orgao::query()
            ->pesquisar($request->validated('search'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->porPagina())
            ->withQueryString()
            ->through(fn (Orgao $orgao) => new OrgaoResource($orgao));
    }

    public function show(Orgao $orgao): OrgaoResource
    {
        return new OrgaoResource($orgao);
    }

    public function store(OrgaoRequest $request): JsonResponse
    {
        return OrgaoResource::make(Orgao::create($request->validated()))
            ->response()
            ->setStatusCode(201);
    }

    public function update(OrgaoRequest $request, Orgao $orgao): OrgaoResource
    {
        $orgao->update($request->validated());

        return new OrgaoResource($orgao);
    }

    public function destroy(Orgao $orgao): Response
    {
        abort_if($orgao->despesas()->exists(), 409, 'Este órgão possui despesas vinculadas e não pode ser excluído.');

        $orgao->delete();

        return response()->noContent();
    }
}
