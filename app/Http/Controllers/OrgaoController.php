<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrgaoRequest;
use App\Http\Requests\PaginacaoRequest;
use App\Models\Orgao;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class OrgaoController extends Controller
{
    public function index(): Collection
    {
        return Orgao::orderBy('name')->get();
    }

    public function paginated(PaginacaoRequest $request): LengthAwarePaginator
    {
        return Orgao::query()
            ->when($request->validated('search'), fn (Builder $q, string $termo) => $q->whereLike('name', "%{$termo}%"))
            ->orderBy('name')
            ->paginate($request->porPagina())
            ->withQueryString();
    }

    public function show(Orgao $orgao): Orgao
    {
        return $orgao;
    }

    public function store(OrgaoRequest $request): JsonResponse
    {
        return response()->json(Orgao::create($request->validated()), 201);
    }

    public function update(OrgaoRequest $request, Orgao $orgao): Orgao
    {
        $orgao->update($request->validated());

        return $orgao;
    }

    public function destroy(Orgao $orgao): Response|JsonResponse
    {
        if ($orgao->despesas()->exists()) {
            return response()->json(['message' => 'Este órgão possui despesas vinculadas e não pode ser excluído.'], 409);
        }

        $orgao->delete();

        return response()->noContent();
    }
}
