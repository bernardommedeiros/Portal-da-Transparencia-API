<?php

namespace App\Http\Resources;

use App\Models\Despesa;
use App\Support\Acesso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Despesa */
class DespesaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'orgao_id' => $this->orgao_id,
            'fornecedor_id' => $this->fornecedor_id,
            'descricao' => Acesso::texto($this->descricao),
            'valor' => $this->valor,
            // Sem hora nem fuso: com eles, o dia 1º viraria o mês anterior no Brasil.
            'data_despesa' => $this->data_despesa->toDateString(),
            'comprovante_path' => $this->comprovante_path,
            'comprovante_mime' => $this->comprovante_mime,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'orgao' => OrgaoResource::make($this->orgao),
            'fornecedor' => FornecedorResource::make($this->fornecedor),
        ];
    }
}
