<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ComprovanteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // O tipo é conferido pelo conteúdo do arquivo, não pelo nome.
            'file' => ['bail', 'required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }
}
