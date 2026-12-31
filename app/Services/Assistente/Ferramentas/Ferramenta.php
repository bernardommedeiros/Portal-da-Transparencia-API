<?php

namespace App\Services\Assistente\Ferramentas;

use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Orgao;
use App\Services\Assistente\ConsultaRecusada;
use App\Services\Assistente\Entidades;
use App\Services\Assistente\PerguntasSugeridas;
use App\Services\Assistente\Recorte;
use App\Services\Assistente\Resultado;
use App\Services\TotaisDeDespesas;
use App\Support\DadosPessoais;
use App\Support\Formato;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * Uma consulta somente leitura. Só chega ao banco depois de conferir todos os argumentos: um filtro inválido
 * é recusado, e não ignorado, para a resposta não trazer um total maior do que o pedido.
 */
abstract class Ferramenta
{
    private const MAIOR_VALOR = 9999999999999.99;

    private const SEM_DADOS = 'Não há despesas registradas com esses critérios.';

    public function __construct(
        protected readonly TotaisDeDespesas $totais,
        private readonly Entidades $entidades,
    ) {}

    abstract public function nome(): string;

    abstract public function descricao(): string;

    /** @return array<string, Type> */
    abstract public function parametros(JsonSchema $schema): array;

    /** @return array<string, list<mixed>> */
    abstract protected function regras(): array;

    /** @param array<string, mixed> $dados */
    abstract protected function consultar(array $dados): Resultado;

    /**
     * @param  array<array-key, mixed>  $argumentos
     *
     * @throws ConsultaRecusada
     */
    final public function executar(array $argumentos): Resultado
    {
        // A IA costuma mandar null no lugar de um parâmetro opcional.
        $argumentos = array_map(fn ($valor) => is_array($valor) ? Arr::whereNotNull($valor) : $valor, Arr::whereNotNull($argumentos));
        $regras = $this->regras();

        if ($sobras = array_diff_key($argumentos, $regras)) {
            throw new ConsultaRecusada('Há '.count($sobras).' parâmetro(s) que não existem. Os aceitos são: '.implode(', ', array_filter(array_keys($regras), fn ($r) => ! str_contains($r, '.'))).'.');
        }

        array_walk_recursive($argumentos, function (mixed $valor) {
            if (is_string($valor) && (str_contains($valor, "\0") || ! mb_check_encoding($valor, 'UTF-8'))) {
                throw new ConsultaRecusada('Há caracteres inválidos nos parâmetros.');
            }
        });

        $validacao = Validator::make($argumentos, $regras, [
            'regex' => 'O campo :attribute deve ser um mês no formato AAAA-MM.',
            'array' => 'O campo :attribute só aceita: '.implode(', ', array_keys(self::regrasDosFiltros())).'.',
            'boolean' => 'O campo :attribute deve ser verdadeiro ou falso.',
        ]);

        if ($validacao->fails()) {
            throw new ConsultaRecusada(implode(' ', $validacao->errors()->all()));
        }

        return $this->consultar($validacao->validated());
    }

    /** @return array<string, list<mixed>> */
    protected static function regrasDosFiltros(): array
    {
        return [
            'busca' => ['string', 'min:2', 'max:100'],
            'orgao' => ['string', 'min:2', 'max:255'],
            'fornecedor' => ['string', 'min:2', 'max:255'],
            'de' => ['string', Recorte::REGRA_DO_MES],
            'ate' => ['string', Recorte::REGRA_DO_MES],
            'valor_min' => ['numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAIOR_VALOR],
            'valor_max' => ['numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAIOR_VALOR],
            'comprovante' => ['string', 'in:sim,nao'],
        ];
    }

    /** @return list<mixed> */
    protected static function regraDoLimite(): array
    {
        return ['numeric', 'integer', 'between:1,15'];
    }

    /** @return array<string, Type> */
    protected static function parametrosDosFiltros(JsonSchema $schema): array
    {
        return [
            'busca' => $schema->string()->description('Palavras da descrição do gasto, no singular e sem artigos. Ex.: "merenda". Não use para órgão nem empresa.'),
            'orgao' => $schema->string()->description('Nome do órgão ou da secretaria (quem gastou), como o cidadão escreveu.'),
            'fornecedor' => $schema->string()->description('Nome ou CNPJ da empresa (quem recebeu).'),
            'de' => $schema->string()->description('Primeiro mês, no formato AAAA-MM. Exige "ate": para abril, de e ate são o mesmo mês; para "desde abril", ate é o mês de hoje.'),
            'ate' => $schema->string()->description('Último mês, no formato AAAA-MM. Sozinho, começa na primeira despesa registrada.'),
            'valor_min' => $schema->number()->description('Valor mínimo de cada despesa, em reais.'),
            'valor_max' => $schema->number()->description('Valor máximo de cada despesa, em reais.'),
            'comprovante' => $schema->string()->enum(['sim', 'nao'])->description('Só despesas com (sim) ou sem (nao) comprovante anexado.'),
        ];
    }

    /** @param array<string, mixed> $dados */
    protected function recorte(array $dados): Recorte
    {
        [$de, $ate] = $this->periodo($dados['de'] ?? null, $dados['ate'] ?? null);
        $min = isset($dados['valor_min']) ? (float) $dados['valor_min'] : null;
        $max = isset($dados['valor_max']) ? (float) $dados['valor_max'] : null;

        if ($min !== null && $max !== null && $min > $max) {
            throw new ConsultaRecusada('O valor mínimo é maior que o máximo.');
        }

        return new Recorte(
            orgao: isset($dados['orgao']) ? $this->entidades->orgao($dados['orgao']) : null,
            fornecedor: isset($dados['fornecedor']) ? $this->entidades->fornecedor($dados['fornecedor']) : null,
            de: $de,
            ate: $ate,
            busca: isset($dados['busca']) ? $this->busca($dados['busca']) : null,
            min: $min,
            max: $max,
            comprovante: $dados['comprovante'] ?? null,
        );
    }

    /** @param array{assunto: string, por?: string, recortes: list<Recorte>} $contexto */
    protected function semDados(Recorte $recorte, array $contexto): Resultado
    {
        return new Resultado(
            frase: self::SEM_DADOS,
            dados: ['consultado' => $recorte->descrever(), 'resultado' => self::SEM_DADOS, 'total' => Formato::moeda(0), 'quantidade' => 0],
            recorte: $recorte->descrever(),
            contexto: $contexto,
            conferir: ['rotulo' => 'Ver a busca no portal', 'rota' => $recorte->endereco()],
            sugestoes: [PerguntasSugeridas::ORGAO_QUE_MAIS_GASTOU, PerguntasSugeridas::MAIORES_DESPESAS],
        );
    }

    /** @return array{rotulo: string, rota: string} */
    protected function conferir(Recorte $recorte, int $quantidade, string $ordem = 'maior'): array
    {
        $rotulo = $quantidade === 1 ? 'a despesa' : 'as '.Formato::plural($quantidade, 'despesa', 'despesas');

        return ['rotulo' => "Conferir {$rotulo}", 'rota' => $recorte->endereco($ordem)];
    }

    /** @return array{tipo: string, id: int, nome: string, cor?: int, motivo?: int} */
    protected static function quem(Orgao|Fornecedor $quem): array
    {
        return Arr::whereNotNull([
            'tipo' => $quem instanceof Orgao ? 'orgao' : 'fornecedor',
            'id' => $quem->id,
            'nome' => DadosPessoais::esconder($quem->name),
            'cor' => $quem instanceof Orgao ? $quem->cor : null,
            'motivo' => $quem instanceof Orgao ? $quem->motivo : null,
        ]);
    }

    protected static function mesAtual(): string
    {
        return today(Despesa::FUSO)->format('Y-m');
    }

    /** Comparar um mês pela metade com um inteiro engana, então a resposta sempre avisa. */
    protected static function mesIncompleto(Recorte ...$recortes): ?string
    {
        $atual = self::mesAtual();

        foreach ($recortes as $recorte) {
            if ($recorte->de !== null && $recorte->de <= $atual && $recorte->ate >= $atual) {
                return ucfirst(Formato::mes($atual)).' ainda não terminou.';
            }
        }

        return null;
    }

    /** @return array{aviso?: string} O que a IA precisa saber da ressalva, sem escrevê-la de novo. */
    protected static function avisar(?string $ressalva): array
    {
        return $ressalva === null ? [] : ['aviso' => "{$ressalva} O portal já acrescenta esta frase à resposta: não a repita."];
    }

    /**
     * A tela e as frases precisam do par. "Até março" começa na primeira despesa. Só com o primeiro mês não dá para
     * saber se era "em março" ou "desde março", e a IA às vezes manda assim: ela precisa dizer.
     *
     * @return array{?string, ?string}
     */
    private function periodo(?string $de, ?string $ate): array
    {
        if ($de !== null && $ate === null) {
            throw new ConsultaRecusada("Faltou \"ate\". Consulte de novo, sem perguntar ao cidadão: se era só esse mês, ate={$de}; se era \"desde\" ele, ate=".max($de, self::mesAtual()).'.');
        } elseif ($ate !== null && $de === null) {
            $primeira = Despesa::min('data_despesa');
            $de = $primeira ? min($ate, Carbon::parse($primeira)->format('Y-m')) : $ate;
        }

        if ($de > $ate) {
            throw new ConsultaRecusada('O primeiro mês vem depois do último.');
        }

        return [$de, $ate];
    }

    private function busca(string $busca): string
    {
        $busca = trim($busca);

        if (DadosPessoais::esconder($busca) !== $busca || str_contains($busca, 'retirado]')) {
            throw new ConsultaRecusada('O portal não procura pessoas por CPF, e-mail ou telefone.');
        }

        // Além disso a API ignora o resto das palavras, e a tela do app não: os totais ficariam diferentes.
        if (count(preg_split('/\s+/u', $busca)) > Despesa::MAXIMO_DE_PALAVRAS) {
            throw new ConsultaRecusada('Use no máximo '.Despesa::MAXIMO_DE_PALAVRAS.' palavras na busca.');
        }

        return $busca;
    }
}
