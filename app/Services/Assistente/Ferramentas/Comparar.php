<?php

namespace App\Services\Assistente\Ferramentas;

use App\Services\Assistente\ConsultaRecusada;
use App\Services\Assistente\PerguntasSugeridas;
use App\Services\Assistente\Recorte;
use App\Services\Assistente\Resultado;
use App\Support\Formato;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class Comparar extends Ferramenta
{
    private const LADOS = ['primeiro', 'segundo'];

    public function nome(): string
    {
        return 'comparar';
    }

    public function descricao(): string
    {
        return 'Compara dois órgãos, duas empresas, dois assuntos ou dois períodos e já traz a diferença e a variação. Use sempre que a pergunta disser "mais que", "menos que", "aumentou" ou "compare". Repita nos dois lados o filtro que vale para ambos.';
    }

    public function parametros(JsonSchema $schema): array
    {
        $lado = fn () => $schema->object(self::parametrosDosFiltros($schema))->required();

        return ['primeiro' => $lado(), 'segundo' => $lado()];
    }

    protected function regras(): array
    {
        $regras = [];

        foreach (self::LADOS as $lado) {
            $regras[$lado] = ['present', 'array:'.implode(',', array_keys(self::regrasDosFiltros()))];
            foreach (self::regrasDosFiltros() as $campo => $regra) {
                $regras["{$lado}.{$campo}"] = ['sometimes', ...$regra];
            }
        }

        return $regras;
    }

    protected function consultar(array $dados): Resultado
    {
        $recortes = array_map(fn (string $lado) => $this->recorte($dados[$lado] ?? []), self::LADOS);

        if ($recortes[0]->valores() === $recortes[1]->valores()) {
            throw new ConsultaRecusada('Os dois lados são iguais. Escolha órgãos, empresas ou períodos diferentes.');
        }

        $lados = [$this->lado($recortes[0], $recortes[1]), $this->lado($recortes[1], $recortes[0])];
        [$maior, $menor] = $lados[1]['total'] > $lados[0]['total'] ? array_reverse($lados) : $lados;
        $diferenca = round($maior['total'] - $menor['total'], 2);
        $comuns = array_values(array_intersect($recortes[0]->descrever(), $recortes[1]->descrever()));
        $ressalva = $recortes[0]->periodo() === $recortes[1]->periodo() ? null : self::mesIncompleto(...$recortes);

        return new Resultado(
            frase: $diferenca === 0.0
                ? 'Os dois lados têm o mesmo total: '.Formato::moeda($maior['total']).'.'
                : "{$maior['nome']} tem o maior total: ".Formato::moeda($diferenca).' a mais que '.self::noMeioDaFrase($menor['nome'])
                    .($menor['total'] > 0 ? ', ou '.Formato::porcento($diferenca / $menor['total']).' acima' : '').'.',
            dados: [
                'consultado' => $comuns,
                'primeiro' => $this->resumo($lados[0], $lados[1]),
                'segundo' => $this->resumo($lados[1], $lados[0]),
                'diferenca' => Formato::moeda($diferenca),
                'maior' => $diferenca === 0.0 ? 'os dois são iguais' : $maior['nome'],
                ...self::avisar($ressalva),
            ],
            recorte: $comuns ?: $this->semNadaEmComum($recortes, $lados),
            contexto: ['assunto' => 'comparacao', 'recortes' => $recortes],
            quadro: ['tipo' => 'comparacao', 'lados' => $lados],
            sugestoes: [PerguntasSugeridas::MES_A_MES, PerguntasSugeridas::QUEM_MAIS_RECEBEU],
            ressalva: $ressalva,
        );
    }

    /**
     * @param  list<Recorte>  $recortes
     * @param  list<array<string, mixed>>  $lados
     * @return list<string>
     */
    private function semNadaEmComum(array $recortes, array $lados): array
    {
        foreach ($recortes as $recorte) {
            if ($recorte->orgao || $recorte->fornecedor) {
                return array_column($lados, 'nome');
            }
        }

        return ['todos os órgãos'];
    }

    /** @return array{nome: string, quem?: array<string, mixed>, total: float, quantidade: int, rota: string} */
    private function lado(Recorte $recorte, Recorte $outro): array
    {
        $so = implode(', ', array_diff($recorte->descrever(), $outro->descrever()));
        $quem = match (true) {
            $recorte->orgao?->id !== $outro->orgao?->id => $recorte->orgao,
            $recorte->fornecedor?->id !== $outro->fornecedor?->id => $recorte->fornecedor,
            default => null,
        };

        return [
            'nome' => $so === '' ? 'Total geral' : mb_strtoupper(mb_substr($so, 0, 1)).mb_substr($so, 1),
            ...($quem ? ['quem' => self::quem($quem)] : []),
            ...$this->totais->geral($recorte->filtros()),
            'rota' => $recorte->endereco('maior'),
        ];
    }

    /**
     * @param  array<string, mixed>  $lado
     * @param  array<string, mixed>  $outro
     * @return array<string, mixed>
     */
    private function resumo(array $lado, array $outro): array
    {
        $variacao = $outro['total'] > 0 ? ($lado['total'] - $outro['total']) / $outro['total'] : null;

        return [
            'nome' => $lado['nome'],
            'total' => Formato::moeda($lado['total']),
            'quantidade' => $lado['quantidade'],
            'em_relacao_ao_outro' => match (true) {
                $variacao === null => 'sem percentual, porque o outro lado é zero',
                $variacao === 0.0 => 'igual',
                default => Formato::porcento(abs($variacao)).($variacao > 0 ? ' acima' : ' abaixo'),
            },
        ];
    }

    /** "Abril de 2026" vira "abril de 2026"; um nome próprio fica como está. */
    private static function noMeioDaFrase(string $nome): string
    {
        return preg_match('/^(\p{Lu}\p{Ll}+ de 20\d\d|Busca por|A partir de R|Até R|(Com|Sem) comprovante|Todo o período|Total geral)/u', $nome) ? mb_strtolower(mb_substr($nome, 0, 1)).mb_substr($nome, 1) : $nome;
    }
}
