<?php

namespace App\Http\Resources;

use App\Models\Orgao;
use App\Support\Acesso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Orgao */
class OrgaoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => Acesso::texto($this->name),
            'cor' => $this->cor,
            'motivo' => $this->motivo,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
