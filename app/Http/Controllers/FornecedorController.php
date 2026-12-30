<?php

namespace App\Http\Controllers;

use App\Http\Requests\BuscaRequest;
use App\Http\Requests\FornecedorRequest;
use App\Http\Resources\FornecedorResource;
use App\Models\Fornecedor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class FornecedorController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return FornecedorResource::collection(Fornecedor::orderBy('name')->orderBy('id')->get());
    }

    public function paginated(BuscaRequest $request): LengthAwarePaginator
    {
        return Fornecedor::query()
            ->pesquisar($request->validated('search'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->porPagina())
            ->withQueryString()
            ->through(fn (Fornecedor $fornecedor) => new FornecedorResource($fornecedor));
    }

    public function show(Fornecedor $fornecedor): FornecedorResource
    {
        return new FornecedorResource($fornecedor);
    }

    public function store(FornecedorRequest $request): JsonResponse
    {
        return FornecedorResource::make(Fornecedor::create($request->validated()))
            ->response()
            ->setStatusCode(201);
    }

    public function update(FornecedorRequest $request, Fornecedor $fornecedor): FornecedorResource
    {
        $fornecedor->update($request->validated());

        return new FornecedorResource($fornecedor);
    }

    public function destroy(Fornecedor $fornecedor): Response
    {
        abort_if($fornecedor->despesas()->exists(), 409, 'Este fornecedor possui despesas vinculadas e não pode ser excluído.');

        $fornecedor->delete();

        return response()->noContent();
    }
}
