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

    /** Quem recebe um bloco grande de IPv6 pode trocar de /64 à vontade; juntos, os /64 do mesmo /48 têm este tanto. */
    private const VEZES_NO_BLOCO = 4;

    /** O limite por minuto soma os últimos 60 segundos em partes de 10, para a virada do minuto não soltar o dobro. */
    private const PARTE = 10;

    /** @throws Falha */
    public function contarPergunta(string $ip): void
    {
        $dia = today(Despesa::FUSO)->toDateString();

        $this->contarVisitante($ip, 'perguntas:minuto', 60, 'visitante_minuto', 'limite_visitante');
        $this->contarVisitante($ip, "perguntas:{$dia}", 86400, 'visitante_dia', 'limite_visitante_dia');
    }

    /**
     * Reserva uma chamada ao provedor antes de ela sair: primeiro na conta do visitante, depois na do portal.
     *
     * @throws Falha
     */
    public function reservarChamada(string $ip): void
    {
        $dia = today(Despesa::FUSO)->toDateString();
        $diaDoProvedor = today(self::FUSO_DO_PROVEDOR)->toDateString();

        $this->contarVisitante($ip, 'chamadas:minuto', 60, 'visitante_chamadas_minuto', 'limite_visitante');
        $this->contarVisitante($ip, "chamadas:{$dia}", 86400, 'visitante_chamadas_dia', 'limite_visitante_dia');
        $this->contarNoMinuto();
        $this->contar("assistente:ia:dia:{$diaDoProvedor}", 90000, self::maximo('chamadas_dia'), 'cota_dia');
    }

    /**
     * A vaga do visitante, que conversa com a IA uma vez por vez, e uma das vagas do portal.
     * Quem recebe precisa liberá-las; se o processo morrer, elas vencem sozinhas.
     *
     * @return list<Lock>
     *
     * @throws Falha
     */
    public function ocuparVagas(string $ip): array
    {
        $validade = (int) config('assistente.tempo.total') + 15;
        $doVisitante = Cache::lock('assistente:conversa:'.self::redes($ip)[0], $validade);

        if (! $doVisitante->get()) {
            throw new Falha('ocupado');
        }

        for ($vaga = 1; $vaga <= self::maximo('conversas'); $vaga++) {
            $doPortal = Cache::lock("assistente:vaga:{$vaga}", $validade);

            if ($doPortal->get()) {
                return [$doPortal, $doVisitante];
            }
        }

        $doVisitante->release();

        throw new Falha('ocupado');
    }

    /** @param 'limite_visitante'|'limite_visitante_dia' $codigo */
    private function contarVisitante(string $ip, string $oque, int $segundos, string $limite, string $codigo): void
    {
        foreach (self::redes($ip) as $i => $rede) {
            $this->contar("assistente:{$oque}:{$rede}", $segundos, self::maximo($limite) * ($i === 0 ? 1 : self::VEZES_NO_BLOCO), $codigo);
        }
    }

    /**
     * Soma primeiro e confere depois: a soma é atômica, então duas requisições juntas não passam pela última vaga.
     *
     * @param  'limite_visitante'|'limite_visitante_dia'|'cota_dia'  $codigo
     */
    private function contar(string $chave, int $segundos, int $maximo, string $codigo): void
    {
        if (RateLimiter::increment($chave, $segundos) > $maximo) {
            throw new Falha($codigo);
        }
    }

    private function contarNoMinuto(): void
    {
        $agora = intdiv(now()->getTimestamp(), self::PARTE);
        $chaves = array_map(fn (int $parte) => "assistente:ia:parte:{$parte}", range($agora - intdiv(60, self::PARTE), $agora));

        Cache::add(end($chaves), 0, 60 + 2 * self::PARTE);
        Cache::increment(end($chaves));

        if (array_sum(Cache::many($chaves)) > self::maximo('chamadas_minuto')) {
            // A chamada não vai sair, então não conta.
            Cache::decrement(end($chaves));

            throw new Falha('cota_minuto');
        }
    }

    private static function maximo(string $limite): int
    {
        return (int) config("assistente.limites.{$limite}");
    }

    /**
     * Uma casa recebe um bloco /64 inteiro de IPv6; contar cada endereço deixaria o limite sem efeito.
     *
     * @return non-empty-list<string> A rede do visitante e, no IPv6, o /48 em volta. Só o resumo, nunca o endereço.
     */
    private static function redes(string $ip): array
    {
        $bytes = (string) @inet_pton($ip);

        $redes = match (true) {
            strlen($bytes) !== 16 => [$ip],
            // IPv4 escrito como IPv6: "::ffff:1.2.3.4".
            str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff") => [(string) inet_ntop(substr($bytes, 12))],
            default => [bin2hex(substr($bytes, 0, 8)), bin2hex(substr($bytes, 0, 6))],
        };

        return array_map(fn (string $rede) => hash_hmac('sha256', $rede, (string) config('app.key')), $redes);
    }
}
