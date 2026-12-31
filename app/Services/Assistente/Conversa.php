<?php

namespace App\Services\Assistente;

use Illuminate\Support\Carbon;

/** O que acontece durante uma pergunta: consultas feitas, chamadas à IA e tempo gasto. */
class Conversa
{
    private const FERRAMENTAS_POR_RODADA = 3;

    private const FERRAMENTAS_POR_PERGUNTA = 5;

    /** @var list<Resultado> */
    public array $resultados = [];

    /** @var list<string> Nomes oferecidos ao cidadão quando o que ele escreveu não bastou. */
    public array $opcoes = [];

    /** @var list<string> */
    public array $ferramentas = [];

    public int $chamadas = 0;

    /** Uma consulta deu erro no servidor: não é resposta, é para tentar de novo. */
    public bool $consultaFalhou = false;

    private int $naRodada = 0;

    private readonly Carbon $inicio;

    public function __construct()
    {
        $this->inicio = now();
    }

    /**
     * Quantos segundos a próxima chamada à IA pode levar.
     *
     * @throws Falha
     */
    public function tempoParaChamar(): int
    {
        $resta = (int) config('assistente.tempo.total') - $this->milissegundos() / 1000;

        if ($resta < 1) {
            throw new Falha('indisponivel');
        }

        return (int) min($resta, (int) config('assistente.tempo.chamada'));
    }

    public function contarChamada(): void
    {
        $this->chamadas++;
        $this->naRodada = 0;
    }

    /** Conta também as recusadas: insistir com argumentos errados gasta o mesmo limite. */
    public function podeConsultar(string $ferramenta): bool
    {
        if ($this->naRodada >= self::FERRAMENTAS_POR_RODADA || count($this->ferramentas) >= self::FERRAMENTAS_POR_PERGUNTA) {
            return false;
        }

        $this->naRodada++;
        $this->ferramentas[] = $ferramenta;

        return true;
    }

    public function milissegundos(): int
    {
        return (int) $this->inicio->diffInMilliseconds(now());
    }
}
