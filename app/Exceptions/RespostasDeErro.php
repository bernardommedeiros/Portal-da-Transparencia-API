<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/** O app exibe "message" diretamente ao usuário, então todas as mensagens saem em português. */
final class RespostasDeErro
{
    public static function registrar(Exceptions $exceptions): void
    {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (AuthenticationException $e) => self::json(401, 'Faça login para realizar esta ação.'));
        $exceptions->render(fn (NotFoundHttpException $e) => self::json(404, 'Registro não encontrado.'));
        $exceptions->render(fn (MethodNotAllowedHttpException $e) => self::json(405, 'Esta operação não existe neste endereço.', $e->getHeaders()));
        $exceptions->render(fn (PostTooLargeException $e) => self::json(413, 'O arquivo é grande demais para ser enviado.'));
        $exceptions->render(fn (TooManyRequestsHttpException $e) => self::json(429, 'Muitas requisições. Aguarde um momento e tente novamente.', $e->getHeaders()));

        // A validação já barra os dois casos abaixo; aqui chega só quem perdeu a corrida para outra requisição.
        $exceptions->render(fn (UniqueConstraintViolationException $e) => self::json(409, 'Já existe um registro com estes dados.'));
        $exceptions->render(fn (QueryException $e) => self::violaChaveEstrangeira($e)
            ? self::json(409, 'Este registro está ligado a outro que acabou de mudar. Atualize a página e tente novamente.')
            : null);

        $exceptions->respond(function (Response $response) {
            if (! $response instanceof JsonResponse || config('app.debug')) {
                return $response;
            }

            $mensagem = match ($response->getData()->message ?? null) {
                'Server Error' => 'Ocorreu um erro no servidor. Tente novamente em instantes.',
                'Service Unavailable' => 'O serviço está em manutenção. Tente novamente em instantes.',
                default => null,
            };

            return $mensagem ? $response->setData(['message' => $mensagem]) : $response;
        });
    }

    /** @param array<string, mixed> $cabecalhos */
    private static function json(int $status, string $mensagem, array $cabecalhos = []): JsonResponse
    {
        return response()->json(['message' => $mensagem], $status, $cabecalhos);
    }

    private static function violaChaveEstrangeira(QueryException $e): bool
    {
        // 23503 é o código do PostgreSQL; o SQLite dos testes só diz isso no texto.
        return (string) $e->getCode() === '23503' || str_contains($e->getMessage(), 'FOREIGN KEY constraint failed');
    }
}
