<?php

namespace App\Http\Requests;

class BuscaRequest extends PaginacaoRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }
}
