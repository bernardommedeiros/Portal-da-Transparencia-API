<?php

namespace App\Services\Assistente;

use App\Support\DadosPessoais;
use Illuminate\Support\Str;

/**
 * Confere o que a IA escreveu antes de mostrar. O texto sai simples, e na dúvida sobre qualquer número entra
 * a frase pronta do servidor.
 */
class RevisorDeTexto
{
    private const NAO_CONFIRMADO = 'Não consegui confirmar essa resposta nos dados do portal. Tente perguntar sobre um órgão, uma empresa ou um período.';

    /** Sem caminho depois, "fim.Depois" é só falta de espaço: valem os finais de endereço mais comuns. */
    private const FINAIS_DE_ENDERECO = 'com|org|net|gov|edu|mil|br|io|app|dev|info|site|online|store|shop|xyz|top|club|biz|link|click|live|ly|gl|gg|tv|cc|me|co|ai|ru|cn|tk|pt|eu|uk';

    /**
     * @param  list<Resultado>  $resultados
     * @param  list<string>  $opcoes  Nomes que as consultas ofereceram para o cidadão escolher.
     * @return array{string, ?Resultado} O texto e a consulta que ele explica.
     */
    public function revisar(string $texto, array $resultados, array $opcoes = []): array
    {
        $texto = $this->simplificar($texto);
        $provas = new Provas($resultados, $opcoes);
        $numeros = $provas->numerosDoTexto($texto);

        if ($resultados === []) {
            return [$texto !== '' && $numeros === [] ? $texto : self::NAO_CONFIRMADO, null];
        }

        $escolhido = $provas->maisCitado($numeros ?? []);
        // Trocar os lados de uma comparação muda tudo, e o texto da IA não ganha nada da frase pronta.
        $temComparacao = in_array('comparacao', array_map(fn (Resultado $r) => $r->contexto['assunto'], $resultados), true);
        $confere = $texto !== '' && ! $temComparacao && $numeros !== null
            && $provas->confirmam($numeros) && $provas->dizemOMesmoDono($texto) && $this->contaOEmpate($texto, $escolhido);

        return [$confere ? $texto : $escolhido->frase, $escolhido];
    }

    private function contaOEmpate(string $texto, Resultado $resultado): bool
    {
        return ! isset($resultado->dados['empate']) || preg_match('/empat|mesm[oa] (?:valor|total)|igua(?:l|is)\b/iu', $texto) === 1;
    }

    private function simplificar(string $texto): string
    {
        // Repete porque "&amp;lt;" e "<<b>b>" só mostram a marcação depois da primeira limpeza.
        do {
            $antes = $texto;
            $texto = (string) preg_replace('~</?[a-z!][^<>]*>~iu', '', html_entity_decode($texto, ENT_QUOTES | ENT_HTML5));
        } while ($texto !== $antes);

        $texto = (string) preg_replace([
            '/!\[[^\]]*\]\([^)]*\)/u',
            '/\[([^\]]*)\]\([^)]*\)/u',
            '~\b[a-z][a-z0-9+.-]*://\S+|\b(?:www\.|mailto:|javascript:)\S+~iu',
            '~(?<![\p{L}\d@.-])(?:[\p{L}\d](?:[\p{L}\d-]*[\p{L}\d])?\.)+(?:[a-z]{2,24}/\S*|(?:'.self::FINAIS_DE_ENDERECO.')(?![\p{L}\d]))~iu',
            '~(?<![\w/])/(?:despesas|orgaos|fornecedores|graficos)\S*~iu',
            '/^\s*(?:#{1,6}|>|[-*•])\s+/mu',
            '/\*+|`+|~~|__+|\||[<>]/u',
            '/\s+/u',
        ], ['', '$1', '', '', '', '', '', ' '], $texto);

        return Str::trim(DadosPessoais::esconder($texto));
    }
}
