<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filtros da lista paginada e dos totais. */
class FiltroDespesaRequest extends FormRequest
{
    public function rules(): array
    {
        return self::regrasPara($this);
    }

    /** @return array<string, list<mixed>> */
    public static function regrasPara(FormRequest $request): array
    {
        $minValido = is_string($request->input('valor_min')) && is_numeric($request->input('valor_min'));
        $inicio = $request->input('data_inicio');
        $inicioValido = is_string($inicio) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) === 1;

        return [
            'search' => ['nullable', 'string', 'max:255'],
            'orgao_id' => ['nullable', 'integer', 'min:1'],
            'fornecedor_id' => ['nullable', 'integer', 'min:1'],
            'valor_min' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'valor_max' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99', ...($minValido ? ['gte:valor_min'] : [])],
            'data_inicio' => ['nullable', 'date_format:Y-m-d'],
            'data_fim' => ['nullable', 'date_format:Y-m-d', ...($inicioValido ? ['after_or_equal:data_inicio'] : [])],
            'comprovante' => ['nullable', Rule::in(['sim', 'nao'])],
        ];
    }
}
