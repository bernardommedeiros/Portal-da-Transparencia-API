<?php

namespace App\Http\Controllers;

use App\Http\Requests\FornecedorRequest;
use App\Http\Requests\PaginacaoRequest;
use App\Models\Fornecedor;
use App\Support\Documento;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class FornecedorController extends Controller
{
    public function index(): Collection
    {
        return Fornecedor::orderBy('name')->orderBy('id')->get();
    }

    public function paginated(PaginacaoRequest $request): LengthAwarePaginator
    {
        return Fornecedor::query()
            ->when($request->validated('search'), fn (Builder $q, string $termo) => $q->where(
                fn (Builder $q) => $q
                    ->whereLike('name', "%{$termo}%")
                    ->orWhereLike('document', '%'.Documento::normalizar($termo).'%'),
            ))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->porPagina())
            ->withQueryString();
    }

    public function show(Fornecedor $fornecedor): Fornecedor
    {
        return $fornecedor;
    }

    public function store(FornecedorRequest $request): JsonResponse
    {
        return response()->json(Fornecedor::create($request->validated()), 201);
    }

    public function update(FornecedorRequest $request, Fornecedor $fornecedor): Fornecedor
    {
        $fornecedor->update($request->validated());

        return $fornecedor;
    }

    public function destroy(Fornecedor $fornecedor): Response|JsonResponse
    {
        if ($fornecedor->despesas()->exists()) {
            return response()->json(['message' => 'Este fornecedor possui despesas vinculadas e não pode ser excluído.'], 409);
        }

        $fornecedor->delete();

        return response()->noContent();
    }
}
