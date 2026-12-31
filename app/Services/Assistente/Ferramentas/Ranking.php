<?php

namespace App\Services\Assistente\Ferramentas;

use App\Models\Fornecedor;
use App\Models\Orgao;
use App\Services\Assistente\PerguntasSugeridas;
use App\Services\Assistente\Recorte;
use App\Services\Assistente\Resultado;
use App\Support\DadosPessoais;
use App\Support\EnderecoDoApp;
use App\Support\Formato;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;

class Ranking extends Ferramenta
{
    private const MAXIMO_DE_NOMES = 3;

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
        $empatados = $linhas->where('total', $primeiro['total'])->pluck('quem.nome')->all();
        $intensidade = $menos ? 'menos' : 'mais';
        $verbo = $por === 'orgao' ? 'gast' : 'receb';
        $valor = Formato::moeda($primeiro['total']).', ou '.Formato::porcento($primeiro['fracao']).' do total consultado';
        $ressalva = $menos ? $this->semDespesas($por, $recorte, $todos) : null;

        return new Resultado(
            frase: count($empatados) === 1
                ? "{$recorte->emPeriodo()}, {$primeiro['quem']['nome']} foi quem {$intensidade} {$verbo}".($por === 'orgao' ? 'ou' : 'eu').": {$valor}."
                : "{$recorte->emPeriodo()}, ".self::resumirNomes($empatados)." empataram como quem {$intensidade} {$verbo}".($por === 'orgao' ? 'ou' : 'eu').": {$valor}, cada.",
            dados: [
                'consultado' => $recorte->descrever(),
                'total' => Formato::moeda($geral['total']),
                'quantidade' => $geral['quantidade'],
                $por === 'orgao' ? 'orgaos_com_despesas' : 'fornecedores_com_despesas' => $todos->count(),
                ...(count($empatados) > 1 ? ['empate' => self::resumirNomes($empatados).' têm o mesmo total. Diga que empataram; nenhum está na frente.'] : []),
                ...self::avisar($ressalva),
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
            ressalva: $ressalva,
        );
    }

    /**
     * Quem não gastou nada não entra no quadro, mas a tela que o cidadão abre em seguida mostra.
     *
     * @param  Collection<int, array{quem: Orgao|Fornecedor, total: float, quantidade: int}>  $comDespesas
     */
    private function semDespesas(string $por, Recorte $recorte, Collection $comDespesas): ?string
    {
        // Com um órgão escolhido no filtro, os outros não foram consultados.
        if ($por === 'orgao' ? $recorte->orgao : $recorte->fornecedor) {
            return null;
        }

        $outros = ($por === 'orgao' ? Orgao::query() : Fornecedor::query())->whereIntegerNotInRaw('id', $comDespesas->pluck('quem.id')->all());
        $quantos = $outros->count();

        if ($quantos === 0) {
            return null;
        }

        [$um, $varios] = $por === 'orgao' ? ['órgão', 'órgãos'] : ['fornecedor', 'fornecedores'];
        $nomes = $quantos > self::MAXIMO_DE_NOMES ? '' : ': '.Formato::lista(
            array_values($outros->orderBy('name')->get()->map(fn (Orgao|Fornecedor $quem) => DadosPessoais::esconder($quem->name))->all())
        );

        return 'A lista só tem quem aparece em alguma despesa; nesta consulta, '.Formato::plural($quantos, "{$um} não teve", "{$varios} não tiveram")." nenhuma{$nomes}.";
    }

    /** @param list<string> $nomes */
    private static function resumirNomes(array $nomes): string
    {
        return count($nomes) > self::MAXIMO_DE_NOMES
            ? Formato::lista([...array_slice($nomes, 0, self::MAXIMO_DE_NOMES), 'mais '.(count($nomes) - self::MAXIMO_DE_NOMES)])
            : Formato::lista($nomes);
    }
}
