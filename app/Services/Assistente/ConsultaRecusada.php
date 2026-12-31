<?php

namespace App\Services\Assistente;

use RuntimeException;

/** A ferramenta não consultou o banco. A mensagem é do servidor e volta à IA, que corrige o pedido ou pergunta ao cidadão. */
class ConsultaRecusada extends RuntimeException
{
    /** @param list<string> $opcoes Nomes do portal que a mensagem oferece ao cidadão. */
    public function __construct(string $mensagem, public readonly array $opcoes = [])
    {
        parent::__construct($mensagem);
    }
}
