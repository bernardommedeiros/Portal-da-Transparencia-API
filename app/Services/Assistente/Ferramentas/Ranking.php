<?php

namespace App\Services\Assistente\Ferramentas;

use App\Services\Assistente\PerguntasSugeridas;
use App\Services\Assistente\Resultado;
use App\Support\EnderecoDoApp;
use App\Support\Formato;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class Ranking extends Ferramenta
{
    public function nome(): string
    {
        return 'ranking';
    }

    public function descricao(): string
    {
        return 'Quem mais ou menos gastou (por orgao) ou recebeu (por fornecedor), com posição, total, quantidade de despesas e parte do total.';
    }

    public function parametros(JsonSchema $schema): array
    {
        return [
            'por' => $schema->string()->enum(['orgao', 'fornecedor'])->description('orgao para quem gastou; fornecedor para quem recebeu.')->required(),
            ...self::parametrosDosFiltros($schema),
            'ordem' => $schema->string()->enum(['maior', 'menor'])->description('maior (padrão) começa por quem tem o maior total.'),
            'limite' => $schema->integer()->min(1)->max(15)->description('Quantos mostrar. Padrão: 5.'),
        ];
    }

    protected function regras(): array
    {
        return [
            'por' => ['required', 'string', 'in:orgao,fornecedor'],
            ...self::regrasDosFiltros(),
            'ordem' => ['string', 'in:maior,menor'],
            'limite' => self::regraDoLimite(),
        ];
    }

    protected function consultar(array $dados): Resultado
    {
        $por = $dados['por'];
        $recorte = $this->recorte($dados);
        $contexto = ['assunto' => 'ranking', 'por' => $por, 'recortes' => [$recorte]];
        $geral = $this->totais->geral($recorte->filtros());

        if ($geral['quantidade'] === 0) {
            return $this->semDados($recorte, $contexto);
        }

        $todos = $this->totais->por($por, $recorte->filtros());
        $linhas = $todos->map(fn (array $linha, int $i) => [
            'quem' => self::quem($linha['quem']),
            'posicao' => $i + 1,
            'total' => $linha['total'],
            'fracao' => round($linha['total'] / $geral['total'], 4),
            'rota' => $recorte->com([$por => $linha['quem']])->endereco('maior'),
        ]);

        $menos = ($dados['ordem'] ?? 'maior') === 'menor';
        $itens = ($menos ? $linhas->reverse() : $linhas)->take((int) ($dados['limite'] ?? 5))->values();
        $primeiro = $itens[0];
        $verbo = ($menos ? 'menos' : 'mais').($por === 'orgao' ? ' gastou' : ' recebeu');

        return new Resultado(
            frase: "{$recorte->emPeriodo()}, {$primeiro['quem']['nome']} foi quem {$verbo}: ".Formato::moeda($primeiro['total']).', ou '.Formato::porcento($primeiro['fracao']).' do total consultado.',
            dados: [
                'consultado' => $recorte->descrever(),
                'total' => Formato::moeda($geral['total']),
                'quantidade' => $geral['quantidade'],
                $por === 'orgao' ? 'orgaos_com_despesas' : 'fornecedores_com_despesas' => $todos->count(),
                'itens' => $itens->map(fn (array $item) => [
                    'posicao' => $item['posicao'],
                    'nome' => $item['quem']['nome'],
                    'total' => Formato::moeda($item['total']),
                    'quantidade' => $todos[$item['posicao'] - 1]['quantidade'],
                    'parte_do_total' => Formato::porcento($item['fracao']),
                ])->all(),
            ],
            recorte: $recorte->descrever(),
            contexto: $contexto,
            quadro: ['tipo' => 'ranking', 'itens' => $itens->all()],
            // As telas de órgãos e fornecedores somam todo o período; com filtro, quem mostra os mesmos números é Despesas.
            conferir: $recorte->vazio()
                ? ['rotulo' => $por === 'orgao' ? 'Ver todos os órgãos' : 'Ver todos os fornecedores', 'rota' => EnderecoDoApp::TODOS[$por]]
                : $this->conferir($recorte, $geral['quantidade']),
            sugestoes: [$por === 'orgao' ? PerguntasSugeridas::QUEM_MAIS_RECEBEU : PerguntasSugeridas::ORGAO_QUE_MAIS_GASTOU, PerguntasSugeridas::MES_A_MES],
        );
    }
}
