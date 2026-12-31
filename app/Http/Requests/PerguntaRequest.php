<?php

namespace App\Http\Requests;

use App\Models\Fornecedor;
use App\Models\Orgao;
use App\Services\Assistente\Entidades;
use App\Services\Assistente\Recorte;
use App\Support\DadosPessoais;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/** A pergunta e, se ela continua a conversa, o que a resposta anterior consultou. Chave desconhecida é recusada. */
class PerguntaRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'pergunta' => ['bail', 'required', 'string', 'min:2', 'max:500'],
            'contexto' => ['sometimes', 'array:assunto,por,recortes'],
            'contexto.assunto' => ['required_with:contexto', 'string', 'in:total,ranking,despesas,comparacao,meses'],
            'contexto.por' => ['sometimes', 'string', 'in:orgao,fornecedor'],
            'contexto.recortes' => ['required_with:contexto', 'list', 'between:1,2'],
            'contexto.recortes.*' => ['array:orgao_id,fornecedor_id,de,ate,busca,min,max,comprovante'],
            'contexto.recortes.*.orgao_id' => ['sometimes', 'integer:strict', 'between:1,999999999999999999'],
            'contexto.recortes.*.fornecedor_id' => ['sometimes', 'integer:strict', 'between:1,999999999999999999'],
            'contexto.recortes.*.de' => ['sometimes', 'string', Recorte::REGRA_DO_MES],
            'contexto.recortes.*.ate' => ['sometimes', 'string', Recorte::REGRA_DO_MES],
            'contexto.recortes.*.busca' => ['sometimes', 'string', 'max:100'],
            'contexto.recortes.*.min' => ['sometimes', 'numeric:strict', 'between:0,9999999999999.99'],
            'contexto.recortes.*.max' => ['sometimes', 'numeric:strict', 'between:0,9999999999999.99'],
            'contexto.recortes.*.comprovante' => ['sometimes', 'string', 'in:sim,nao'],
        ];
    }

    public function messages(): array
    {
        return [
            'contexto.*' => 'O contexto da conversa não é válido. Comece uma pergunta nova.',
            'contexto.recortes.*' => 'O contexto da conversa não é válido. Comece uma pergunta nova.',
            'contexto.recortes.*.*' => 'O contexto da conversa não é válido. Comece uma pergunta nova.',
        ];
    }

    /** Só o corpo: um parâmetro no endereço não completa nem muda a pergunta. */
    public function validationData(): array
    {
        $dados = $this->json()->all();

        return is_string($dados['pergunta'] ?? null) ? [...$dados, 'pergunta' => trim($dados['pergunta'])] : $dados;
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if (array_diff_key($this->validationData(), ['pergunta' => 1, 'contexto' => 1])) {
                $validator->errors()->add('pergunta', 'Envie só a pergunta e o contexto.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->validationData()['contexto']['recortes'] ?? [] as $recorte) {
                if (($recorte['de'] ?? '') > ($recorte['ate'] ?? '9999') || ($recorte['min'] ?? 0) > ($recorte['max'] ?? INF)) {
                    $validator->errors()->add('contexto', 'O contexto da conversa não é válido. Comece uma pergunta nova.');
                }
            }
        }];
    }

    public function pergunta(): string
    {
        return DadosPessoais::esconder($this->validated('pergunta'));
    }

    /**
     * O contexto como a IA o lê: com os nomes dos filtros das ferramentas e os nomes do banco no lugar dos ids.
     *
     * @return array<string, mixed>|null Nulo também quando o órgão ou o fornecedor não existe mais.
     */
    public function consultaAnterior(): ?array
    {
        if (! $contexto = $this->validated('contexto')) {
            return null;
        }

        $filtros = [];
        foreach ($contexto['recortes'] as $recorte) {
            $orgao = isset($recorte['orgao_id']) ? Orgao::find($recorte['orgao_id']) : null;
            $fornecedor = isset($recorte['fornecedor_id']) ? Fornecedor::find($recorte['fornecedor_id']) : null;

            if ((isset($recorte['orgao_id']) && ! $orgao) || (isset($recorte['fornecedor_id']) && ! $fornecedor)) {
                return null;
            }

            $filtros[] = (object) Arr::whereNotNull([
                'orgao' => $orgao ? Entidades::nomear($orgao) : null,
                'fornecedor' => $fornecedor ? Entidades::nomear($fornecedor) : null,
                'de' => $recorte['de'] ?? null,
                'ate' => $recorte['ate'] ?? null,
                'busca' => isset($recorte['busca']) ? DadosPessoais::esconder($recorte['busca']) : null,
                'valor_min' => $recorte['min'] ?? null,
                'valor_max' => $recorte['max'] ?? null,
                'comprovante' => $recorte['comprovante'] ?? null,
            ]);
        }

        return [...Arr::only($contexto, ['assunto', 'por']), 'filtros' => $filtros];
    }
}
