<?php

namespace App\Services\Assistente;

use App\Support\Texto;

/** O que as consultas de uma pergunta comprovam: quais números existem, em que meses e de quem é cada um. */
final class Provas
{
    private const MESES = 'janeiro|fevereiro|marco|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro';

    private const NUMERO = '(\d{1,3}(?:\.\d{3})+(?:,\d+)?|\d+(?:,\d+)?)(?![\d]|[.,]\d)';

    private const PEQUENOS = ['dois' => 2, 'duas' => 2, 'tres' => 3, 'quatro' => 4, 'cinco' => 5, 'seis' => 6, 'sete' => 7, 'oito' => 8, 'nove' => 9, 'dez' => 10, 'onze' => 11, 'doze' => 12];

    /** O que sobra depois dos números reconhecidos e não dá para conferir: outra moeda, conta, fração ou valor por extenso. */
    private const SEM_CONFERENCIA = '/[\p{N}%€£¥$]|\b(?:usd|eur|dolar(?:es)?|euros?|reais|centavos?|por cento|porcento|pontos? percentua(?:l|is)'
        .'|(?:um|uma) (?:real|quinto|decimo|centesimo)|e mei[oa]|metade|tercos?|terca parte|quartos?|quintos?|decimos?|dobr\w+|tripl\w+|\w*[dr]upl\w+|vezes'
        .'|treze|quatorze|catorze|quinze|dezess?eis|dezessete|dezoito|dezenove|vinte|trinta|quarenta|cinquenta|sessenta|setenta|oitenta|noventa|cem|centos?'
        .'|(?:duz|trez|quatroc|seisc|setec|oitoc|novec)ent[oa]s|quinhent[oa]s|centenas?|dezenas?|duzias?|mil|milhar(?:es)?|(?:mi|bi|tri)lh(?:ao|oes))\b/u';

    /** Campos que dizem de quem ou do que é o número ao lado. */
    private const DONOS = ['orgao', 'fornecedor', 'descricao', 'mes'];

    /** Não identificam um nome, mesmo que só apareçam em um. */
    private const COMUNS = ['para', 'pela', 'pelo', 'sobre', 'entre', 'como', 'mais', 'menos', 'todo', 'toda', 'todos', 'todas', 'cada', 'quem', 'despesa', 'despesas', 'gasto', 'gastos', 'compra', 'compras', 'pagamento', 'valor', 'total', 'maior', 'menor', 'publico', 'publica', ...Entidades::GENERICAS];

    /** @var list<array{numeros: list<string>, donos: array<string, string>}> Cada linha dos resultados, com seus donos. */
    private array $linhas = [];

    /** @var list<list<string>> Os números de cada resultado. */
    private array $porResultado = [];

    /** @var list<string> */
    private array $nomes = [];

    /**
     * @param  list<Resultado>  $resultados
     * @param  list<string>  $opcoes
     */
    public function __construct(private readonly array $resultados, array $opcoes = [])
    {
        array_push($this->nomes, ...$opcoes);

        foreach ($resultados as $resultado) {
            $antes = count($this->linhas);
            $this->guardar($resultado->dados, $this->donosDoRecorte($resultado), $resultado->contexto['por'] ?? 'orgao');
            $filtros = [];

            foreach ($resultado->contexto['recortes'] as $recorte) {
                $filtros = [...$filtros, ...array_map(self::reais(...), array_filter([$recorte->min, $recorte->max], is_float(...)))];
                $recorte->busca !== null && $this->nomes[] = $recorte->busca;
                $filtros[] = 'meses'.$this->duracao($recorte);
            }

            $this->linhas[] = ['numeros' => $filtros, 'donos' => []];
            $this->porResultado[] = array_merge(...array_column(array_slice($this->linhas, $antes), 'numeros'));
        }

        // O nome mais comprido sai primeiro: "Compra 12 B" antes de "Compra 12".
        $this->nomes = array_values(array_unique(array_filter(array_map(Texto::simplificar(...), $this->nomes), fn (string $nome) => preg_match('/\p{L}.{3}|.{3}\p{L}/u', $nome) === 1)));
        usort($this->nomes, fn (string $a, string $b) => strlen($b) <=> strlen($a));
    }

    /**
     * Os números escritos no texto, fora nomes e datas do período. Nulo se algum não dá para conferir.
     *
     * @return list<string>|null
     */
    public function numerosDoTexto(string $texto): ?array
    {
        $texto = $this->semDatas($this->semNomes(Texto::simplificar($texto)));

        // Sobrou um mês fora do que foi consultado: o valor pode ser de outro período.
        if ($this->resultados !== [] && preg_match('/\b(?:'.self::MESES.')\b/u', $texto)) {
            return null;
        }

        return $this->ler($texto);
    }

    /** @param list<string> $numeros */
    public function confirmam(array $numeros): bool
    {
        return array_diff($numeros, ...[array_merge([], ...$this->porResultado)]) === [];
    }

    /**
     * No empate vale a última consulta, que costuma ser a definitiva.
     *
     * @param  list<string>  $numeros
     */
    public function maisCitado(array $numeros): Resultado
    {
        $pontos = array_map(fn (array $doResultado) => count(array_intersect($numeros, $doResultado)), $this->porResultado);

        return $this->resultados[max(array_keys($pontos, max([0, ...$pontos]), true))];
    }

    /** "A Educação gastou R$ 1.500,50" não passa se esse valor é só da Saúde. */
    public function dizemOMesmoDono(string $texto): bool
    {
        // O ponto de "Ltda." não termina a frase.
        $texto = (string) preg_replace('/\b(ltda|cia|s\.a|s\/a)\./u', '$1', Texto::simplificar($texto));

        foreach (self::DONOS as $campo) {
            $marcas = $this->marcas($campo);
            $citado = null;

            foreach (preg_split('/(?<=[.;!?])\s+/u', $texto) as $frase) {
                $naFrase = $this->citados($frase, $marcas);
                $partes = count($naFrase) === 1 ? [$frase] : preg_split('/[,;:]\s+|\s(?:e|enquanto|mas|ja|contra|seguid[oa]s?)\s/u', $frase);

                foreach ($partes as $parte) {
                    $nomes = $this->citados($parte, $marcas);
                    // Sem nome novo, a oração continua falando do último: "Já a Educação foi menor, com R$ 500,17".
                    $citado = count($nomes) === 1 ? $nomes[0] : ($nomes === [] ? $citado : null);

                    // Com vários nomes na frase e nenhum ao lado do valor, não dá para saber de quem ele é.
                    if (($citado !== null || count($naFrase) > 1) && ! $this->podeSerDe($campo, $citado, $this->numerosDoTexto($parte) ?? [])) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /** @param list<string> $numeros */
    private function podeSerDe(string $campo, ?string $dono, array $numeros): bool
    {
        foreach ($numeros as $numero) {
            $donos = array_map(
                fn (array $linha) => $linha['donos'][$campo] ?? $dono,
                array_filter($this->linhas, fn (array $linha) => in_array($numero, $linha['numeros'], true)),
            );

            if ($donos !== [] && ! in_array($dono, $donos, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * As palavras que só aparecem em um dos nomes: "educacao" basta para citar a Secretaria de Educação.
     *
     * @return array<string, string> De cada palavra para o nome.
     */
    private function marcas(string $campo): array
    {
        $nomes = array_unique(array_filter(array_column(array_column($this->linhas, 'donos'), $campo)));
        $marcas = $repetidas = [];

        foreach ($nomes as $nome) {
            preg_match_all('/\p{L}{4,}/u', $nome, $palavras);

            foreach (array_unique([$nome, ...array_diff($palavras[0], self::COMUNS)]) as $palavra) {
                isset($marcas[$palavra]) ? $repetidas[$palavra] = true : $marcas[$palavra] = $nome;
            }
        }

        return array_diff_key($marcas, $repetidas);
    }

    /**
     * @param  array<string, string>  $marcas
     * @return list<string>
     */
    private function citados(string $texto, array $marcas): array
    {
        return array_values(array_unique(array_filter(
            $marcas,
            fn (string|int $marca) => preg_match('/(?<![\p{L}\d])'.preg_quote((string) $marca, '/').'(?![\p{L}\d])/u', $texto) === 1,
            ARRAY_FILTER_USE_KEY,
        )));
    }

    /**
     * @param  array<array-key, mixed>  $dados
     * @param  array<string, string>  $donos
     */
    private function guardar(array $dados, array $donos, string $por): void
    {
        $numeros = $partes = [];

        foreach ($dados as $chave => $valor) {
            if (in_array($chave, ['consultado', 'aviso', 'empate', 'data', 'meses_sem_despesas'], true)) {
                continue;
            }
            // No ranking, "nome" é o do órgão ou o do fornecedor.
            $campo = $chave === 'nome' ? $por : $chave;

            if (is_string($valor) && in_array($campo, self::DONOS, true)) {
                $donos[$campo] = Texto::simplificar($valor);
                $campo === 'mes' || $this->nomes[] = $valor;
            } elseif (is_array($valor)) {
                array_is_list($valor) && $numeros[] = 'n'.count($valor);
                $partes[] = $valor;
            } elseif ($chave === 'id' || $chave === 'posicao') {
                array_push($numeros, ...(is_int($valor) ? ["{$chave}{$valor}"] : $this->ler(Texto::simplificar((string) $valor)) ?? []));
            } elseif (is_int($valor)) {
                $numeros[] = "n{$valor}";
            } elseif (is_string($valor)) {
                array_push($numeros, ...$this->ler(Texto::simplificar($valor)) ?? []);
            }
        }

        $this->linhas[] = ['numeros' => $numeros, 'donos' => $donos];

        foreach ($partes as $parte) {
            $this->guardar($parte, $donos, $por);
        }
    }

    /** @return array<string, string> O total de uma consulta só da Saúde também tem dono. */
    private function donosDoRecorte(Resultado $resultado): array
    {
        $recortes = $resultado->contexto['recortes'];

        if (count($recortes) !== 1) {
            return [];
        }

        $donos = array_filter(['orgao' => $recortes[0]->nomeDoOrgao(), 'fornecedor' => $recortes[0]->nomeDoFornecedor()]);
        array_push($this->nomes, ...array_values($donos));

        return array_map(Texto::simplificar(...), $donos);
    }

    private function semNomes(string $texto): string
    {
        foreach ($this->nomes as $nome) {
            $texto = (string) preg_replace('/(?<![\p{L}\d])'.preg_quote($nome, '/').'(?![\p{L}\d])/u', ' ', $texto);
        }

        return $texto;
    }

    /** Retira datas, meses e anos que estão no período consultado ou nos resultados. Os outros ficam e são recusados. */
    private function semDatas(string $texto): string
    {
        $trocar = fn (string $padrao, callable $mes) => function (string $texto) use ($padrao, $mes): string {
            return (string) preg_replace_callback($padrao, fn (array $m) => $this->noPeriodo($mes($m)) ? ' ' : $m[0], $texto);
        };
        $numeroDoMes = fn (string $nome) => sprintf('%02d', array_search($nome, explode('|', self::MESES), true) + 1);
        $dia = '(?:0?[1-9]|[12]\d|3[01])';

        $texto = $trocar("~(?<![\d/]){$dia}/(\d\d)/(\d{4})(?![\d/])~u", fn (array $m) => "{$m[2]}-{$m[1]}")($texto);
        $texto = $trocar('~(?<![\d/-])(\d\d)/(\d{4})(?![\d/])~u', fn (array $m) => "{$m[2]}-{$m[1]}")($texto);
        $texto = $trocar("/(?<![\d,.])(?:{$dia}[oº]?\s+de\s+)?\b(".self::MESES.")\s+(?:de\s+)?(\d{4})\b(?![.,]\d)/u", fn (array $m) => "{$m[2]}-{$numeroDoMes($m[1])}")($texto);
        $texto = $trocar("/(?<![\d,.])(?:{$dia}[oº]?\s+de\s+)?\b(".self::MESES.')\b/u', fn (array $m) => '-'.$numeroDoMes($m[1]))($texto);

        // Um ano só vale onde se fala de tempo: "gastou 2026" e "mais de 2026 despesas" são quantidades.
        return $trocar(
            '/\b(?:em|de|desde|ate|ano|entre|a|e|para|durante)\s+((?:19|20)\d\d)\b(?![.,]\d|\s*%|\s+(?:reais|mil|milh|bilh|por cento|despesa|gasto|compra|registro|lancamento|pagamento|fornecedor|empresa|orgao|secretaria|vez))/u',
            fn (array $m) => "{$m[1]}-",
        )($texto);
    }

    /** @param string $mes "2026-04", só o ano ("2026-") ou só o mês ("-04"). */
    private function noPeriodo(string $mes): bool
    {
        foreach ($this->resultados as $resultado) {
            foreach ($resultado->contexto['recortes'] as $recorte) {
                [$de, $ate] = [$recorte->de, $recorte->ate];

                if ($de === null || $ate === null) {
                    continue;
                }
                if (match (strlen($mes)) {
                    7 => $mes >= $de && $mes <= $ate,
                    5 => $mes >= substr($de, 0, 5) && $mes <= substr($ate, 0, 5),
                    default => $this->duracao($recorte) >= 12 || (substr($de, 4) <= substr($ate, 4)
                        ? $mes >= substr($de, 4) && $mes <= substr($ate, 4)
                        : $mes >= substr($de, 4) || $mes <= substr($ate, 4)),
                }) {
                    return true;
                }
            }

            if (str_contains($this->mesesDe($resultado), $mes)) {
                return true;
            }
        }

        return false;
    }

    /** @return string Os meses escritos nos resultados, como " 2026-04 2026-05". */
    private function mesesDe(Resultado $resultado): string
    {
        $dados = $resultado->dados;
        $meses = '';

        array_walk_recursive($dados, function (mixed $valor, int|string $chave) use (&$meses): void {
            if (! is_string($valor) || ! in_array($chave, ['data', 'mes'], true)) {
                return;
            }
            if (preg_match('~^\d\d/(\d\d)/(\d{4})$~D', $valor, $m)) {
                $meses .= " {$m[2]}-{$m[1]}";
            } elseif (preg_match('/('.self::MESES.') de (\d{4})$/D', Texto::simplificar($valor), $m)) {
                $meses .= sprintf(' %s-%02d', $m[2], array_search($m[1], explode('|', self::MESES), true) + 1);
            }
        });

        return $meses;
    }

    private function duracao(Recorte $recorte): int
    {
        if ($recorte->de === null || $recorte->ate === null) {
            return 0;
        }

        $meses = fn (string $mes) => (int) substr($mes, 0, 4) * 12 + (int) substr($mes, 5);

        return $meses($recorte->ate) - $meses($recorte->de) + 1;
    }

    /**
     * Cada número vira uma etiqueta: "r150050" (centavos), "p75" (por cento), "meses12", "posicao2", "id10" ou "n2" (contagem).
     *
     * @return list<string>|null
     */
    private function ler(string $texto): ?array
    {
        // Sinal de menos, "3x", "10 vezes", zero à esquerda e dígitos de outros alfabetos nunca vêm das consultas.
        if (preg_match('/[-−–]\s*\d|\d\s*x\b|\bx\s*\d|\d\s*vezes|(?<![\d.,])0\d/u', $texto)) {
            return null;
        }

        $escala = '(?:\s*(mil|milhao|milhoes|bilhao|bilhoes)\b)?';
        $numeros = [];
        $tirar = function (string $padrao, callable $etiqueta) use (&$texto, &$numeros): void {
            $texto = (string) preg_replace_callback($padrao, function (array $m) use ($etiqueta, &$numeros): string {
                $numeros[] = $etiqueta($m);

                return ' § ';
            }, $texto);
        };
        $reais = fn (array $m) => self::reais(self::valor($m[1]) * match ($m[2] ?? '') {
            'mil' => 1e3,
            'milhao', 'milhoes' => 1e6,
            'bilhao', 'bilhoes' => 1e9,
            default => 1,
        });
        $inicio = '(?<![\p{L}\d.,$])';

        $tirar('/(?<![\p{L}\d])r\$\s*'.self::NUMERO.$escala.'/u', $reais);
        $tirar("/{$inicio}".self::NUMERO.'\s*(?:%|por cento\b)/u', fn (array $m) => 'p'.self::valor($m[1]));
        $tirar("/{$inicio}".self::NUMERO.$escala.'\s*(?:de\s+)?reais\b/u', $reais);
        $tirar("/{$inicio}".self::NUMERO.'\s*(mil|milhao|milhoes|bilhao|bilhoes)\b/u', $reais);
        $tirar("/{$inicio}(\d[\d.]*,\d\d)(?!\d|[.,]\d)/u", $reais);
        $tirar("/{$inicio}(\d+)\s*[ªº°]/u", fn (array $m) => 'posicao'.$m[1]);
        $tirar('/\b(?:posicao|lugar)\s+(\d+)\b(?![.,]\d)/u', fn (array $m) => 'posicao'.$m[1]);
        $tirar('/\b(?:despesa|numero|id|n[º°.o]{1,2})\s*(\d+)\b(?![.,]\d)/u', fn (array $m) => 'id'.$m[1]);
        $tirar('/\b(\d+)\s+(?:ultimos\s+)?mes(?:es)?\b/u', fn (array $m) => 'meses'.$m[1]);
        $tirar("/{$inicio}".self::NUMERO.'/u', fn (array $m) => 'n'.self::valor($m[1]));

        $palavras = implode('|', array_keys(self::PEQUENOS));
        $tirar("/\b({$palavras})\s+(?:ultimos\s+)?meses\b/u", fn (array $m) => 'meses'.self::PEQUENOS[$m[1]]);
        // "dois milhões" e "cinco por cento" ficam: quem recusa é a regra abaixo, pela palavra seguinte.
        $tirar("/\b({$palavras})\b/u", fn (array $m) => 'n'.self::PEQUENOS[$m[1]]);

        return preg_match(self::SEM_CONFERENCIA, $texto) === 1 ? null : array_values(array_unique($numeros));
    }

    private static function valor(string $escrito): float
    {
        return (float) str_replace(['.', ','], ['', '.'], $escrito);
    }

    private static function reais(float $valor): string
    {
        return 'r'.number_format($valor * 100, 0, '', '');
    }
}
