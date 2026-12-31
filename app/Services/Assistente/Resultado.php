<?php

namespace App\Services\Assistente;

use Illuminate\Support\Arr;

/** O que uma consulta produziu: os dados que a IA lê e as partes da resposta que o app mostra. */
final readonly class Resultado
{
    /**
     * @param  string  $frase  Resposta pronta, usada quando não há IA ou quando o texto dela não serve.
     * @param  array<string, mixed>  $dados  Já em português e formatados, para a IA só copiar.
     * @param  list<string>  $recorte
     * @param  array{assunto: string, por?: string, recortes: list<Recorte>}  $contexto
     * @param  array<string, mixed>|null  $quadro
     * @param  array{rotulo: string, rota: string}|null  $conferir
     * @param  list<string>  $sugestoes
     * @param  string|null  $ressalva  Frase que o cidadão precisa ler junto da resposta, escreva a IA o que escrever.
     */
    public function __construct(
        public string $frase,
        public array $dados,
        public array $recorte,
        public array $contexto,
        public ?array $quadro = null,
        public ?array $conferir = null,
        public array $sugestoes = [],
        public ?string $ressalva = null,
    ) {}

    /** @return array<string, mixed> */
    public function responder(string $texto, string $pergunta): array
    {
        return Arr::whereNotNull([
            'texto' => implode(' ', array_filter([$texto, $this->ressalva])),
            'recorte' => $this->recorte,
            'quadro' => $this->quadro,
            'conferir' => $this->conferir,
            'sugestoes' => array_values(array_diff($this->sugestoes, [$pergunta])),
            'contexto' => [
                ...$this->contexto,
                // Sem filtro nenhum, precisa sair como {} e não como [].
                'recortes' => array_map(fn (Recorte $r) => (object) $r->valores(), $this->contexto['recortes']),
            ],
        ]);
    }
}
