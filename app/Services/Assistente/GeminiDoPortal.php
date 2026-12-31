<?php

namespace App\Services\Assistente;

use Illuminate\Http\Client\PendingRequest;
use Laravel\Ai\Gateway\Gemini\GeminiGateway;
use Laravel\Ai\Providers\Provider;
use Throwable;

/** O acesso do pacote ao Gemini, com o tempo e a quantidade de chamadas sob controle do portal. */
class GeminiDoPortal extends GeminiGateway
{
    protected function client(Provider $provider, ?int $timeout = null): PendingRequest
    {
        return parent::client($provider, $timeout)
            ->connectTimeout((int) config('assistente.tempo.conexao'))
            // A chave vai num cabeçalho: seguir um redirecionamento a entregaria a outro endereço.
            ->withoutRedirecting();
    }

    /** O pacote esperaria e tentaria de novo por conta própria, fora da nossa cota e do nosso tempo. */
    protected function retryAfterSeconds(Throwable $exception): ?int
    {
        return null;
    }
}
