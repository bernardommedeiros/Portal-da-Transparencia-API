<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filtros da lista paginada e dos totais. */
class FiltroDespesaRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'orgao_id' => ['nullable', 'integer'],
            'fornecedor_id' => ['nullable', 'integer'],
            'valor_min' => ['nullable', 'decimal:0,2', 'min:0'],
            'valor_max' => ['nullable', 'decimal:0,2', 'min:0'],
            'data_inicio' => ['nullable', 'date_format:Y-m-d'],
            'data_fim' => ['nullable', 'date_format:Y-m-d'],
            'comprovante' => ['nullable', Rule::in(['sim', 'nao'])],
        ];
    }
}
