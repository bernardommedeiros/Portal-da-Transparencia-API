<?php

namespace App\Services\Assistente;

use App\Models\Despesa;
use App\Services\Assistente\Ferramentas\BuscarDespesas;
use App\Services\Assistente\Ferramentas\Ranking;
use App\Services\Assistente\Ferramentas\ResumirGastos;

/** Perguntas que o app oferece prontas. A resposta sai direto do banco, sem IA nem cota. */
class PerguntasSugeridas
{
    public const ORGAO_QUE_MAIS_GASTOU = 'Qual órgão mais gastou nos últimos 12 meses?';

    public const MAIORES_DESPESAS = 'Quais foram as 5 maiores despesas?';

    public const QUEM_MAIS_RECEBEU = 'Quem mais recebeu dinheiro público?';

    public const MES_A_MES = 'Como foram os gastos mês a mês?';

    public const SEM_COMPROVANTE = 'Quais despesas estão sem comprovante?';

    /** Só o texto exato conta: qualquer mudança pode pedir outra coisa. */
    public function responder(string $pergunta): ?Resultado
    {
        [$ferramenta, $argumentos] = match ($pergunta) {
            self::ORGAO_QUE_MAIS_GASTOU => [Ranking::class, [
                'por' => 'orgao',
                'de' => today(Despesa::FUSO)->startOfMonth()->subMonths(11)->format('Y-m'),
                'ate' => today(Despesa::FUSO)->format('Y-m'),
            ]],
            self::MAIORES_DESPESAS => [BuscarDespesas::class, ['limite' => 5]],
            self::QUEM_MAIS_RECEBEU => [Ranking::class, ['por' => 'fornecedor']],
            self::MES_A_MES => [ResumirGastos::class, ['mes_a_mes' => true]],
            self::SEM_COMPROVANTE => [BuscarDespesas::class, ['comprovante' => 'nao']],
            default => [null, []],
        };

        return $ferramenta ? app($ferramenta)->executar($argumentos) : null;
    }
}
