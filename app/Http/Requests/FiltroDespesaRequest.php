<?php

namespace App\Http\Requests;

class FiltroDespesaRequest extends PaginacaoRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'orgao_id' => ['nullable', 'integer'],
            'fornecedor_id' => ['nullable', 'integer'],
            'valor_min' => ['nullable', 'decimal:0,2', 'min:0'],
            'valor_max' => ['nullable', 'decimal:0,2', 'min:0'],
        ];
    }
}
