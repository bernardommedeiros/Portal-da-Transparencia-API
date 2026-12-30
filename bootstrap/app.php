<?php

use App\Exceptions\RespostasDeErro;
use App\Http\Middleware\CabecalhosDeSeguranca;
use App\Http\Middleware\RecusarTextoInvalido;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->append(CabecalhosDeSeguranca::class);
        $middleware->api(append: RecusarTextoInvalido::class);
    })
    ->withExceptions(RespostasDeErro::registrar(...))
    ->create();
