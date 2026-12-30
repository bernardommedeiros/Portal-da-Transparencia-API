<?php

namespace App\Http\Requests;

use App\Models\Auditoria;
use Illuminate\Validation\Rule;

class FiltroAuditoriaRequest extends PaginacaoRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tipo' => ['nullable', Rule::in(Auditoria::TIPOS)],
            'registro_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
