<?php

namespace App\Http\Resources;

use App\Models\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Auditoria */
class AuditoriaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'acao' => $this->acao,
            'tipo' => $this->tipo,
            'registro_id' => $this->registro_id,
            'antes' => $this->antes,
            'depois' => $this->depois,
            /** @var string|null Nulo quando a alteração veio de um comando do servidor. */
            'usuario' => $this->user?->name,
            'created_at' => $this->created_at,
        ];
    }
}
