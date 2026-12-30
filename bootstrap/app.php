<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // O app exibe "message" diretamente ao usuário, então as mensagens saem em português.
        $exceptions->render(fn (AuthenticationException $e) => response()->json(
            ['message' => 'Faça login para realizar esta ação.'], 401,
        ));
        $exceptions->render(fn (NotFoundHttpException $e) => response()->json(
            ['message' => 'Registro não encontrado.'], 404,
        ));
        $exceptions->render(fn (PostTooLargeException $e) => response()->json(
            ['message' => 'O arquivo é grande demais para ser enviado.'], 413,
        ));
        $exceptions->render(fn (TooManyRequestsHttpException $e) => response()->json(
            ['message' => 'Muitas requisições. Aguarde um momento e tente novamente.'], 429, $e->getHeaders(),
        ));
    })->create();
