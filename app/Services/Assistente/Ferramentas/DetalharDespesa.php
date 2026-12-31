<?php

namespace App\Services\Assistente\Ferramentas;

use App\Models\Despesa;
use App\Services\Assistente\ConsultaRecusada;
use App\Services\Assistente\Entidades;
use App\Services\Assistente\PerguntasSugeridas;
use App\Services\Assistente\Recorte;
use App\Services\Assistente\Resultado;
use App\Support\EnderecoDoApp;
use App\Support\Formato;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class DetalharDespesa extends Ferramenta
{
    public function nome(): string
    {
        return 'detalhar_despesa';
    }

    public function descricao(): string
    {
        return 'Tudo sobre uma despesa, pelo id: valor, data, órgão, empresa, comprovante, parte no total do órgão e posição entre as de mesma descrição. O id vem de outra ferramenta ou do cidadão.';
    }

    public function parametros(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->min(1)->description('Número da despesa.')->required()];
    }

    protected function regras(): array
    {
        return ['id' => ['required', 'numeric', 'integer', 'between:1,999999999999999999']];
    }

    protected function consultar(array $dados): Resultado
    {
        $despesa = Despesa::with(Despesa::RELACOES)->find((int) $dados['id'])
            ?? throw new ConsultaRecusada('Não existe despesa com esse número.');

        $item = BuscarDespesas::citar($despesa);
        $noOrgao = $this->totais->geral(['orgao_id' => $despesa->orgao_id]);
        $parecidas = $this->parecidas($despesa);
        $temComprovante = $despesa->comprovante_path !== null;
        $recorte = new Recorte(orgao: $despesa->orgao);

        return new Resultado(
            frase: "Em {$this->dia($despesa)}, ".Formato::comArtigo($item['orgao']['nome']).' registrou '.Formato::moeda($item['valor'])
                ." para {$item['fornecedor']}: {$item['descricao']}. O comprovante ".($temComprovante ? 'está' : 'não está').' anexado.',
            dados: [
                'id' => $despesa->id,
                'descricao' => $item['descricao'],
                'valor' => Formato::moeda($item['valor']),
                'data' => $this->dia($despesa),
                'orgao' => $item['orgao']['nome'],
                'fornecedor' => Entidades::nomear($despesa->fornecedor),
                'comprovante' => $temComprovante ? 'anexado' : 'não anexado',
                'parte_no_total_do_orgao' => $noOrgao['total'] > 0 ? Formato::porcento($item['valor'] / $noOrgao['total']) : null,
                ...($parecidas ? ['mesma_descricao' => $parecidas] : []),
            ],
            recorte: ["despesa nº {$despesa->id}"],
            contexto: ['assunto' => 'despesas', 'recortes' => [$recorte]],
            quadro: ['tipo' => 'despesas', 'quantidade' => 1, 'soma' => $item['valor'], 'itens' => [$item]],
            conferir: ['rotulo' => 'Conferir a despesa', 'rota' => EnderecoDoApp::despesa($despesa->id)],
            sugestoes: [PerguntasSugeridas::MAIORES_DESPESAS, PerguntasSugeridas::SEM_COMPROVANTE],
        );
    }

    /**
     * Como na página da despesa: só quando há mais de duas com a mesma descrição.
     *
     * @return array{quantidade: int, posicao: string, maior_valor: string, menor_valor: string}|null
     */
    private function parecidas(Despesa $despesa): ?array
    {
        $iguais = fn () => Despesa::query()->where('descricao', $despesa->descricao);

        if (($quantidade = $iguais()->count()) <= 2) {
            return null;
        }

        // Nos empates vem primeiro a mais recente, a ordem em que a página as recebe.
        $dia = $despesa->data_despesa->toDateString();
        $posicao = 1 + $iguais()->where(fn ($q) => $q
            ->where('valor', '>', $despesa->valor)
            ->orWhere(fn ($q) => $q->where('valor', $despesa->valor)->where(fn ($q) => $q
                ->where('data_despesa', '>', $dia)
                ->orWhere(fn ($q) => $q->where('data_despesa', $dia)->where('id', '>', $despesa->id))
            ))
        )->count();

        return [
            'quantidade' => $quantidade,
            'posicao' => match ($posicao) {
                1 => 'a de maior valor',
                $quantidade => 'a de menor valor',
                default => "a {$posicao}ª maior",
            },
            'maior_valor' => Formato::moeda((float) $iguais()->max('valor')),
            'menor_valor' => Formato::moeda((float) $iguais()->min('valor')),
        ];
    }

    private function dia(Despesa $despesa): string
    {
        return Formato::dia($despesa->data_despesa);
    }
}
