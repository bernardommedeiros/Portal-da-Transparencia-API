<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DespesaRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'orgao_id' => ['bail', 'required', 'integer', 'exists:orgaos,id'],
            'fornecedor_id' => ['bail', 'required', 'integer', 'exists:fornecedores,id'],
            'descricao' => ['required', 'string', 'max:255'],
            'valor' => ['bail', 'required', 'decimal:0,2', 'gt:0', 'max:9999999999999.99'],
        ];
    }
}
