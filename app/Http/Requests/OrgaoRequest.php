<?php

namespace App\Http\Requests;

use App\Models\Orgao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrgaoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('orgaos')->ignore($this->route('orgao'))],
            'cor' => ['sometimes', 'integer', 'between:1,'.Orgao::CORES],
        ];
    }
}
