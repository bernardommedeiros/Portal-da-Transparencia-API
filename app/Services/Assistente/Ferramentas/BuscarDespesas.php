<?php

namespace App\Services\Assistente\Ferramentas;

use App\Models\Despesa;
use App\Services\Assistente\PerguntasSugeridas;
use App\Services\Assistente\Resultado;
use App\Support\DadosPessoais;
use App\Support\EnderecoDoApp;
use App\Support\Formato;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class BuscarDespesas extends Ferramenta
{
    public function nome(): string
    {
        return 'buscar_despesas';
    }

    public function descricao(): string
    {
        return 'Lista despesas por assunto, órgão, empresa, período, valor ou comprovante. Diz quantas existem e quanto somam ao todo, mesmo as que não couberam na lista.';
    }

    public function parametros(JsonSchema $schema): array
    {
        return [
            ...self::parametrosDosFiltros($schema),
            'ordem' => $schema->string()->enum(['maior', 'menor', 'recente'])->description('maior valor (padrão), menor valor ou mais recente primeiro.'),
            'limite' => $schema->integer()->min(1)->max(15)->description('Quantas mostrar. Padrão: 5.'),
        ];
    }

    protected function regras(): array
    {
        return [
            ...self::regrasDosFiltros(),
            'ordem' => ['string', 'in:maior,menor,recente'],
            'limite' => self::regraDoLimite(),
        ];
    }

    protected function consultar(array $dados): Resultado
    {
        $recorte = $this->recorte($dados);
        $contexto = ['assunto' => 'despesas', 'recortes' => [$recorte]];
        ['total' => $soma, 'quantidade' => $quantidade] = $this->totais->geral($recorte->filtros());

        if ($quantidade === 0) {
            return $this->semDados($recorte, $contexto);
        }

        $ordem = $dados['ordem'] ?? 'maior';
        $itens = Despesa::with(Despesa::RELACOES)
            ->filtrar($recorte->filtros())
            ->ordenar($ordem)
            ->limit((int) ($dados['limite'] ?? 5))
            ->get()
            ->map(self::citar(...));

        $primeira = $itens->firstOrFail();
        $empatadas = $ordem === 'recente' ? 1 : $this->totais->geral([
            ...$recorte->filtros(), 'valor_min' => $primeira['valor'], 'valor_max' => $primeira['valor'],
        ])['quantidade'];
        $destaque = match (true) {
            $ordem === 'recente' => 'A mais recente é',
            $empatadas > 1 => "{$empatadas} despesas empatam com o {$ordem} valor. Uma delas é",
            default => "A {$ordem} é",
        };
        $resto = $quantidade === 1
            ? 'É a única despesa com esses critérios.'
            : 'Ao todo são '.Formato::plural($quantidade, 'despesa', 'despesas').', somando '.Formato::moeda($soma).'.';

        return new Resultado(
            frase: "{$destaque} de ".Formato::moeda($primeira['valor']).": {$primeira['descricao']}, ".Formato::comArtigo($primeira['orgao']['nome'], 'd').". {$resto}",
            dados: [
                'consultado' => $recorte->descrever(),
                'soma_de_todas' => Formato::moeda($soma),
                'quantidade' => $quantidade,
                ...($empatadas > 1 ? ['empate' => "{$empatadas} despesas têm o {$ordem} valor. Diga que empataram; nenhuma está na frente."] : []),
                'itens' => $itens->map(fn (array $item) => [
                    'id' => $item['id'],
                    'descricao' => $item['descricao'],
                    'valor' => Formato::moeda($item['valor']),
                    'data' => implode('/', array_reverse(explode('-', $item['data']))),
                    'orgao' => $item['orgao']['nome'],
                    'fornecedor' => $item['fornecedor'],
                ])->all(),
            ],
            recorte: $recorte->descrever(),
            contexto: $contexto,
            quadro: ['tipo' => 'despesas', 'quantidade' => $quantidade, 'soma' => $soma, 'itens' => $itens->all()],
            conferir: $this->conferir($recorte, $quantidade, $ordem),
            sugestoes: [PerguntasSugeridas::SEM_COMPROVANTE, PerguntasSugeridas::QUEM_MAIS_RECEBEU],
        );
    }

    /** @return array{id: int, descricao: string, valor: float, data: string, orgao: array<string, mixed>, fornecedor: string, rota: string} */
    public static function citar(Despesa $despesa): array
    {
        return [
            'id' => $despesa->id,
            'descricao' => DadosPessoais::esconder($despesa->descricao),
            'valor' => (float) $despesa->valor,
            'data' => $despesa->data_despesa->toDateString(),
            'orgao' => self::quem($despesa->orgao),
            'fornecedor' => DadosPessoais::esconder($despesa->fornecedor->name),
            'rota' => EnderecoDoApp::despesa($despesa->id),
        ];
    }
}
