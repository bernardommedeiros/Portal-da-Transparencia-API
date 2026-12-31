<?php

use App\Exceptions\RespostasDeErro;
use App\Http\Middleware\CabecalhosDeSeguranca;
use App\Http\Middleware\RecusarTextoInvalido;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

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
        // Estes dois leem o corpo inteiro. No assistente, isso só pode acontecer depois de conferir o tamanho.
        $doAssistente = fn (Request $request) => $request->is('api/assistente/*');
        $middleware->trimStrings(except: [$doAssistente]);
        $middleware->convertEmptyStringsToNull(except: [$doAssistente]);
        $middleware->api(append: RecusarTextoInvalido::class);
    })
    ->withExceptions(RespostasDeErro::registrar(...))
    ->create();
