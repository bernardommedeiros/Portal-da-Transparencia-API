<?php

namespace App\Http\Requests;

use App\Rules\DocumentoValido;
use App\Support\Documento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FornecedorRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Normaliza antes do unique: "12.345..." e "12345..." são o mesmo documento.
        if (is_string($this->input('document'))) {
            $this->merge(['document' => Documento::normalizar($this->input('document'))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'document' => ['bail', 'required', new DocumentoValido, Rule::unique('fornecedores')->ignore($this->route('fornecedor'))],
        ];
    }
}
