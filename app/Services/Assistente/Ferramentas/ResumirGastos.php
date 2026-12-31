<?php

namespace App\Services\Assistente\Ferramentas;

use App\Models\Despesa;
use App\Services\Assistente\PerguntasSugeridas;
use App\Services\Assistente\Recorte;
use App\Services\Assistente\Resultado;
use App\Support\DadosPessoais;
use App\Support\Formato;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;

class ResumirGastos extends Ferramenta
{
    private const MAXIMO_DE_MESES = 12;

    public function nome(): string
    {
        return 'resumir_gastos';
    }

    public function descricao(): string
    {
        return 'Total gasto, quantidade de despesas, valor médio e maior despesa. Com mes_a_mes, traz o total de cada mês (até 12) e os meses de maior e de menor gasto.';
    }

    public function parametros(JsonSchema $schema): array
    {
        return [
            ...self::parametrosDosFiltros($schema),
            'mes_a_mes' => $schema->boolean()->description('Verdadeiro para perguntas sobre a evolução ou sobre qual mês teve mais ou menos gastos.'),
        ];
    }

    protected function regras(): array
    {
        return [...self::regrasDosFiltros(), 'mes_a_mes' => ['boolean']];
    }

    protected function consultar(array $dados): Resultado
    {
        $recorte = $this->recorte($dados);

        return ($dados['mes_a_mes'] ?? false) ? $this->mesAMes($recorte) : $this->total($recorte);
    }

    private function total(Recorte $recorte): Resultado
    {
        $contexto = ['assunto' => 'total', 'recortes' => [$recorte]];
        ['total' => $total, 'quantidade' => $quantidade] = $this->totais->geral($recorte->filtros());

        if ($quantidade === 0) {
            return $this->semDados($recorte, $contexto);
        }

        $media = round($total / $quantidade, 2);
        $maior = Despesa::query()->filtrar($recorte->filtros())->ordenar('maior')->firstOrFail();

        [$orgao, $fornecedor] = [$recorte->nomeDoOrgao(), $recorte->nomeDoFornecedor()];
        $fato = match (true) {
            $fornecedor !== null => "{$fornecedor} recebeu ".Formato::moeda($total).($orgao ? ' '.Formato::comArtigo($orgao, 'd') : ''),
            $orgao !== null => Formato::comArtigo($orgao).' gastou '.Formato::moeda($total),
            default => 'foram gastos '.Formato::moeda($total),
        };

        return new Resultado(
            frase: "{$recorte->emPeriodo()}, {$fato} em ".Formato::plural($quantidade, 'despesa', 'despesas').'.',
            dados: [
                'consultado' => $recorte->descrever(),
                'total' => Formato::moeda($total),
                'quantidade' => $quantidade,
                'media_por_despesa' => Formato::moeda($media),
                'maior_despesa' => ['id' => $maior->id, 'descricao' => DadosPessoais::esconder($maior->descricao), 'valor' => Formato::moeda((float) $maior->valor)],
            ],
            recorte: $recorte->descrever(),
            contexto: $contexto,
            quadro: ['tipo' => 'total', 'total' => $total, 'quantidade' => $quantidade, 'media' => $media],
            conferir: $this->conferir($recorte, $quantidade),
            sugestoes: [$recorte->de ? 'E em todo o período?' : 'E nos últimos 3 meses?', PerguntasSugeridas::QUEM_MAIS_RECEBEU],
        );
    }

    /** Do período pedido ou do último ano, com os meses sem despesa: o desenho não pode esconder um vazio. */
    private function mesAMes(Recorte $pedido): Resultado
    {
        $ate = min($pedido->ate ?? self::mesAtual(), max(self::mesAtual(), $pedido->de ?? ''));
        $maisAntigo = Carbon::parse("{$ate}-01")->subMonths(self::MAXIMO_DE_MESES - 1)->format('Y-m');
        $recorte = $pedido->com(['de' => max($pedido->de ?? $maisAntigo, $maisAntigo), 'ate' => $ate]);

        $contexto = ['assunto' => 'meses', 'recortes' => [$recorte]];
        $porMes = $this->totais->porMes($recorte->filtros())->keyBy('mes');

        if ($porMes->isEmpty()) {
            return $this->semDados($recorte, $contexto);
        }

        $meses = collect();
        for ($mes = Carbon::parse("{$recorte->de}-01"); $mes->format('Y-m') <= $ate; $mes->addMonth()) {
            $chave = $mes->format('Y-m');
            $meses->push([
                'mes' => $chave,
                'total' => $porMes[$chave]['total'] ?? 0.0,
                'rota' => $recorte->com(['de' => $chave, 'ate' => $chave])->endereco('maior'),
            ]);
        }

        // sortBy mantém a ordem dos empates, então vale o mês mais antigo.
        $maior = $meses->sortByDesc('total')->first();
        $menor = $meses->where('total', '>', 0)->sortBy('total')->first();
        $semDespesas = $meses->where('total', '<=', 0)->map(fn (array $m) => Formato::mes($m['mes']))->values()->all();
        $geral = $this->totais->geral($recorte->filtros());
        $empatados = $meses->where('total', $maior['total'])->map(fn (array $m) => Formato::mes($m['mes']))->values()->all();
        $ressalva = self::mesIncompleto($recorte);
        $linha = fn (array $m) => ['mes' => Formato::mes($m['mes']), 'total' => Formato::moeda($m['total'])];

        return new Resultado(
            frase: count($empatados) === 1
                ? ucfirst($empatados[0]).' foi o mês com mais gastos: '.Formato::moeda($maior['total']).'.'
                : ucfirst(Formato::lista($empatados)).' empataram como os meses com mais gastos: '.Formato::moeda($maior['total']).' em cada.',
            dados: [
                'consultado' => $recorte->descrever(),
                ...($pedido->de !== null && $recorte->de !== $pedido->de ? ['periodo' => 'O período pedido é maior: estes são só os últimos 12 meses dele.'] : []),
                'total' => Formato::moeda($geral['total']),
                'quantidade' => $geral['quantidade'],
                ...self::avisar($ressalva),
                ...(count($empatados) > 1 ? ['empate' => Formato::lista($empatados).' têm o mesmo total. Diga que empataram; nenhum está na frente.'] : []),
                'mes_de_maior_gasto' => $linha($maior),
                ...($semDespesas !== []
                    ? ['meses_sem_despesas' => Formato::lista($semDespesas), 'mes_de_menor_gasto_entre_os_com_despesas' => $linha($menor)]
                    : ['mes_de_menor_gasto' => $linha($menor)]),
                'meses' => $meses->map($linha)->all(),
            ],
            recorte: $recorte->descrever(),
            contexto: $contexto,
            quadro: ['tipo' => 'meses', 'meses' => $meses->all()],
            conferir: $this->conferir($recorte, $geral['quantidade']),
            sugestoes: ['Quais foram as maiores despesas de '.Formato::mes($maior['mes']).'?', PerguntasSugeridas::ORGAO_QUE_MAIS_GASTOU],
            ressalva: $ressalva,
        );
    }
}
