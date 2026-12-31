<?php

namespace App\Services\Assistente;

use App\Models\Despesa;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/** Quanto cada visitante pode perguntar e quanto o portal todo pode usar da IA. */
class Limites
{
    /** O dia do Gemini vira à meia-noite da Califórnia. */
    private const FUSO_DO_PROVEDOR = 'America/Los_Angeles';

    /** @throws Falha */
    public function contarPergunta(string $ip): void
    {
        $visitante = hash_hmac('sha256', self::rede($ip), (string) config('app.key'));
        $dia = today(Despesa::FUSO)->toDateString();

        $this->contar("assistente:minuto:{$visitante}", 60, 'visitante_minuto', 'limite_visitante');
        $this->contar("assistente:dia:{$dia}:{$visitante}", 86400, 'visitante_dia', 'limite_visitante_dia');
    }

    /**
     * Reserva uma chamada ao provedor antes de ela sair.
     *
     * @throws Falha
     */
    public function reservarChamada(): void
    {
        $dia = today(self::FUSO_DO_PROVEDOR)->toDateString();

        $this->contar('assistente:ia:minuto', 60, 'chamadas_minuto', 'cota_minuto');
        $this->contar("assistente:ia:dia:{$dia}", 90000, 'chamadas_dia', 'cota_dia');
    }

    /**
     * Uma vaga de conversa com a IA. Quem recebe precisa liberá-la; se o processo morrer, ela vence sozinha.
     *
     * @throws Falha
     */
    public function ocuparVaga(): Lock
    {
        $validade = (int) config('assistente.tempo.total') + 15;

        for ($vaga = 1; $vaga <= (int) config('assistente.limites.conversas'); $vaga++) {
            $trava = Cache::lock("assistente:vaga:{$vaga}", $validade);

            if ($trava->get()) {
                return $trava;
            }
        }

        throw new Falha('ocupado');
    }

    /**
     * Soma primeiro e confere depois: a soma é atômica, então duas requisições juntas não passam pela última vaga.
     *
     * @param  'limite_visitante'|'limite_visitante_dia'|'cota_minuto'|'cota_dia'  $codigo
     */
    private function contar(string $chave, int $segundos, string $limite, string $codigo): void
    {
        if (RateLimiter::increment($chave, $segundos) > (int) config("assistente.limites.{$limite}")) {
            throw new Falha($codigo);
        }
    }

    /** Uma casa recebe um bloco /64 inteiro de IPv6; contar cada endereço deixaria o limite sem efeito. */
    private static function rede(string $ip): string
    {
        $bytes = (string) @inet_pton($ip);

        if (strlen($bytes) !== 16) {
            return $ip;
        }

        // IPv4 escrito como IPv6: "::ffff:1.2.3.4".
        return str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff")
            ? (string) inet_ntop(substr($bytes, 12))
            : bin2hex(substr($bytes, 0, 8));
    }
}
