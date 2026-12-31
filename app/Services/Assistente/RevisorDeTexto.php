<?php

namespace App\Services\Assistente;

use App\Support\DadosPessoais;
use Illuminate\Support\Collection;

/**
 * Confere o que a IA escreveu antes de mostrar. O texto sai simples, e todo número dele precisa ter vindo
 * das consultas desta pergunta; senão entra a frase pronta do servidor.
 */
class RevisorDeTexto
{
    private const NAO_CONFIRMADO = 'Não consegui confirmar essa resposta nos dados do portal. Tente perguntar sobre um órgão, uma empresa ou um período.';

    private const NUMERO = '(\d[\d.]*(?:,\d+)?)';

    private const ESCALA = '(?:\s*(mil|milhão|milhões|bilhão|bilhões)\b)?';

    /** Conta ou valor por extenso, que não dá para conferir. */
    private const SEM_CONFERENCIA = '/\b(dobro|triplo|metade|(\d|duas|três|quatro|cinco|dez)\s+vezes)\b|(?<!\d )(?<!\d)\b(mil|milhão|milhões|bilhão|bilhões|cem|centos?|\p{L}+(entos|enta))\s+(de\s+)?reais\b/iu';

    /** O que nas consultas é texto do banco ou do cidadão, e por isso não prova número nenhum. */
    private const TEXTOS = ['consultado', 'nome', 'descricao', 'orgao', 'fornecedor', 'maior', 'id', 'posicao', 'data'];

    /**
     * @param  list<Resultado>  $resultados
     * @return array{string, ?Resultado} O texto e a consulta que ele explica.
     */
    public function revisar(string $texto, array $resultados): array
    {
        $texto = $this->simplificar($texto);
        $citados = $this->numeros($this->semNomes($texto, $resultados));
        $semConferencia = preg_match(self::SEM_CONFERENCIA, $texto) === 1;

        if ($resultados === []) {
            return [$texto !== '' && $citados === [] && ! $semConferencia ? $texto : self::NAO_CONFIRMADO, null];
        }

        $permitidos = array_map($this->numerosDe(...), $resultados);
        $escolhido = $this->maisCitado($citados, $resultados, $permitidos);
        $confere = $texto !== '' && ! $semConferencia && array_diff($citados, ...[array_merge(...$permitidos)]) === [];

        return [$confere ? $texto : $escolhido->frase, $escolhido];
    }

    private function simplificar(string $texto): string
    {
        $texto = html_entity_decode($texto, ENT_QUOTES | ENT_HTML5);
        $texto = (string) preg_replace([
            '/!\[[^\]]*\]\([^)]*\)/u',
            '/\[([^\]]*)\]\([^)]*\)/u',
            '~</?[a-z!][^>]*>~iu',
            '~\b[a-z][a-z0-9+.-]*://\S+|\b(?:www\.|mailto:|javascript:)\S+~iu',
            '~\b(?:[\w-]+\.)+(?:com|org|net|gov|edu|io|app|dev|info|site)(?:\.[a-z]{2})?\b(?:/\S*)?~iu',
            '~(?<![\w/])/(?:despesas|orgaos|fornecedores|graficos)\S*~iu',
            '/^\s*(?:#{1,6}|>|[-*•])\s+/mu',
            '/\*+|`+|~~|__+|\|/u',
            '/\s+/u',
        ], ['', '$1', '', '', '', '', '', '', ' '], $texto);

        return trim(DadosPessoais::esconder($texto));
    }

    /** Uma descrição como "Apoio a 12 compras" pode ser citada: o número é do nome, não da resposta. */
    private function semNomes(string $texto, array $resultados): string
    {
        $nomes = [];
        foreach ($resultados as $resultado) {
            $dados = $resultado->dados;
            array_walk_recursive($dados, function (mixed $valor, int|string $chave) use (&$nomes) {
                if (is_string($valor) && in_array($chave, ['nome', 'descricao', 'orgao', 'fornecedor'], true) && mb_strlen($valor) > 3) {
                    $nomes[] = $valor;
                }
            });
        }

        return str_ireplace($nomes, ' ', $texto);
    }

    /** @return list<string> Os números que uma consulta comprova. */
    private function numerosDe(Resultado $resultado): array
    {
        $numeros = [];

        $juntar = function (array $dados) use (&$juntar, &$numeros): void {
            foreach ($dados as $chave => $valor) {
                if (in_array($chave, self::TEXTOS, true)) {
                    continue;
                }
                if (is_array($valor)) {
                    // "as 5 maiores despesas": quantos itens vieram também é um número da consulta.
                    if (array_is_list($valor)) {
                        $numeros[] = 'n'.count($valor);
                    }
                    $juntar($valor);
                } elseif (is_int($valor)) {
                    $numeros[] = "n{$valor}";
                } elseif (is_string($valor)) {
                    array_push($numeros, ...$this->numeros($valor));
                }
            }
        };
        $juntar($resultado->dados);

        foreach ($resultado->contexto['recortes'] as $recorte) {
            foreach (array_filter([$recorte->min, $recorte->max], is_float(...)) as $valor) {
                $numeros[] = self::reais($valor);
            }
        }

        return array_values(array_unique($numeros));
    }

    /** @return list<string> Valores ("r150050", em centavos), percentuais ("p75") e contagens ("n2") escritos num texto. */
    private function numeros(string $texto): array
    {
        $achar = fn (string $padrao) => collect(preg_match_all("/{$padrao}/iu", $texto, $m, PREG_SET_ORDER) ? $m : []);

        $dinheiro = Collection::make([
            ...$achar('R\$\s*'.self::NUMERO.self::ESCALA),
            ...$achar(self::NUMERO.self::ESCALA.'\s*(?:de\s+)?reais\b'),
            ...$achar(self::NUMERO.'\s*(mil|milhão|milhões|bilhão|bilhões)\b'),
            ...$achar('(?<![\d.,])(\d[\d.]*,\d{2})(?!\d|\s*(?:%|por\s+cento))'),
        ])->map(fn (array $m) => self::reais(self::valor($m[1]) * match (mb_strtolower($m[2] ?? '')) {
            'mil' => 1e3,
            'milhão', 'milhões' => 1e6,
            'bilhão', 'bilhões' => 1e9,
            default => 1,
        }));

        $percentuais = $achar(self::NUMERO.'\s*(?:%|por\s+cento)')->map(fn (array $m) => 'p'.self::valor($m[1]));

        $contagens = $achar('(?<![\d.,])(\d[\d.]*)\s+(?:(?:maiores|menores|outras|primeiras|únicas)\s+)?(?:despesas?|gastos|compras|registros|lançamentos|pagamentos)\b')
            ->map(fn (array $m) => 'n'.self::valor($m[1]));

        $porExtenso = $achar('\b(duas|três|quatro|cinco|seis|sete|oito|nove|dez|onze|doze)\s+(?:(?:maiores|menores|outras|primeiras|únicas)\s+)?(?:despesas|compras)\b')
            ->map(fn (array $m) => 'n'.(array_search(mb_strtolower($m[1]), ['duas', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez', 'onze', 'doze'], true) + 2));

        return $dinheiro->merge($percentuais)->merge($contagens)->merge($porExtenso)->unique()->values()->all();
    }

    /**
     * No empate vale a última consulta, que costuma ser a definitiva.
     *
     * @param  list<string>  $citados
     * @param  non-empty-list<Resultado>  $resultados
     * @param  list<list<string>>  $permitidos
     */
    private function maisCitado(array $citados, array $resultados, array $permitidos): Resultado
    {
        $pontos = array_map(fn (array $numeros) => count(array_intersect($citados, $numeros)), $permitidos);

        return $resultados[max(array_keys($pontos, max($pontos), true))];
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
