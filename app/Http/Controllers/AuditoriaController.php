<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltroAuditoriaRequest;
use App\Http\Resources\AuditoriaResource;
use App\Models\Auditoria;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AuditoriaController extends Controller
{
    /** Quem criou, editou ou excluiu cada registro, da alteração mais nova para a mais antiga. */
    public function index(FiltroAuditoriaRequest $request): LengthAwarePaginator
    {
        $filtros = $request->validated();

        return Auditoria::with('user')
            ->when($filtros['tipo'] ?? null, fn ($q, $tipo) => $q->where('tipo', $tipo))
            ->when($filtros['registro_id'] ?? null, fn ($q, $id) => $q->where('registro_id', $id))
            ->orderByDesc('id')
            ->paginate($request->porPagina())
            ->withQueryString()
            ->through(fn (Auditoria $linha) => new AuditoriaResource($linha));
    }
}
