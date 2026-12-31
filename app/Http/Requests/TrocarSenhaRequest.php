<?php

namespace App\Http\Requests;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class TrocarSenhaRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'current_password' => ['bail', 'required', 'string', 'current_password:sanctum'],
            'password' => [
                'bail', 'required', 'string', 'min:'.User::SENHA_MINIMA, 'max:72', 'different:current_password',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('A nova senha não pode passar de 72 bytes.');
                    }
                },
            ],
        ];
    }
}
