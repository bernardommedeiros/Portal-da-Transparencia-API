<?php

namespace App\Http\Resources;

use App\Models\Fornecedor;
use App\Support\Acesso;
use App\Support\Documento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Fornecedor */
class FornecedorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => Acesso::texto($this->name),
            // CPF é dado pessoal: sem login, só os dígitos do meio aparecem.
            'document' => Acesso::gestor() ? $this->document : Documento::esconderCpf($this->document),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
