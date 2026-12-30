<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PaginacaoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'between:1,1000000'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function porPagina(): int
    {
        return (int) ($this->validated('per_page') ?? 15);
    }
}
