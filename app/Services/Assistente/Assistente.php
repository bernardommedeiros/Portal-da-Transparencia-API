<?php

namespace App\Services\Assistente;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Responde uma pergunta do cidadão: direto do banco, se ela é das prontas, ou com a IA. */
class Assistente
{
    public function __construct(
        private readonly PerguntasSugeridas $sugeridas,
        private readonly Limites $limites,
        private readonly RevisorDeTexto $revisor,
    ) {}

    public static function ativo(): bool
    {
        return config('assistente.ativo') && filled(config('ai.providers.gemini.key'));
    }

    /**
     * @param  string  $pergunta  Já sem dados pessoais.
     * @param  array<string, mixed>|null  $anterior  O que a resposta anterior consultou, com nomes no lugar dos ids.
     * @return array<string, mixed>
     *
     * @throws Falha
     */
    public function responder(string $pergunta, ?array $anterior, string $ip): array
    {
        $inicio = now();

        if ($pronta = $this->sugeridas->responder($pergunta)) {
            $this->registrar('sugerida', (int) $inicio->diffInMilliseconds(now()));

            return $pronta->responder($pronta->frase, $pergunta);
        }

        return $this->conversar($pergunta, $anterior, $ip);
    }

    /**
     * @param  array<string, mixed>|null  $anterior
     * @return array<string, mixed>
     */
    private function conversar(string $pergunta, ?array $anterior, string $ip): array
    {
        $vagas = $this->limites->ocuparVagas($ip);
        $conversa = new Conversa;
        $texto = '';
        $falha = null;
        $causa = null;

        try {
            $texto = (new Agente($conversa, $this->limites, $ip))->perguntar($pergunta, $anterior);
        } catch (Falha $e) {
            $falha = $e;
        } catch (Throwable $e) {
            // A exceção pode trazer o corpo do provedor: daqui só sai o nome da classe.
            $falha = new Falha('indisponivel');
            $causa = class_basename($e);
        } finally {
            foreach ($vagas as $vaga) {
                rescue(fn () => $vaga->release(), report: false);
            }
        }

        if ($conversa->resultados === [] && ($texto === '' || $conversa->consultaFalhou)) {
            $falha ??= new Falha('indisponivel');
            $this->registrar($falha->codigo, $conversa->milissegundos(), $conversa, $causa);

            throw $falha;
        }

        // Se a IA parou depois de consultar, a frase pronta ainda responde.
        [$texto, $resultado] = $this->revisor->revisar($texto, $conversa->resultados, $conversa->opcoes);
        $this->registrar($falha ? "frase_pronta:{$falha->codigo}" : 'ok', $conversa->milissegundos(), $conversa, $causa);

        return $resultado?->responder($texto, $pergunta) ?? [
            'texto' => $texto,
            'recorte' => [],
            'sugestoes' => array_values(array_diff([PerguntasSugeridas::ORGAO_QUE_MAIS_GASTOU, PerguntasSugeridas::MAIORES_DESPESAS], [$pergunta])),
        ];
    }

    /** Nunca a pergunta, os argumentos, o endereço de quem perguntou nem a resposta do provedor. */
    private function registrar(string $codigo, int $ms, ?Conversa $conversa = null, ?string $causa = null): void
    {
        Log::info('assistente', array_filter([
            'id' => (string) Str::uuid(),
            'codigo' => $codigo,
            'ms' => $ms,
            'chamadas' => $conversa->chamadas ?? 0,
            'ferramentas' => $conversa->ferramentas ?? [],
            'erro' => $causa,
        ], fn ($valor) => $valor !== null));
    }
}
