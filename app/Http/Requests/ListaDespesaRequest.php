<?php

namespace App\Http\Requests;

use App\Models\Despesa;
use Illuminate\Validation\Rule;

class ListaDespesaRequest extends PaginacaoRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...FiltroDespesaRequest::regrasPara($this),
            'ordem' => ['nullable', Rule::in(Despesa::ORDENS)],
        ];
    }
}
