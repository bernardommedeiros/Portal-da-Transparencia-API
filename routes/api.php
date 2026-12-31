<?php

use App\Http\Controllers\AssistenteController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ComprovanteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DespesaController;
use App\Http\Controllers\FornecedorController;
use App\Http\Controllers\OrgaoController;
use App\Http\Middleware\ReceberPergunta;
use App\Http\Middleware\RecusarTextoInvalido;
use App\Http\Middleware\TratarComoVisitante;
use Illuminate\Support\Facades\Route;

// Até 18 dígitos: acima disso o id estoura o bigint do PostgreSQL.
Route::pattern('orgao', '[0-9]{1,18}');
Route::pattern('fornecedor', '[0-9]{1,18}');
Route::pattern('despesa', '[0-9]{1,18}');

// O limiter nomeado separa os contadores por IP e e-mail, fora do limite geral de consulta.
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

// O assistente tem limites próprios, por visitante e por uso da IA.
Route::middleware(TratarComoVisitante::class)->group(function () {
    Route::get('assistente', [AssistenteController::class, 'estado']);
    Route::post('assistente/perguntas', [AssistenteController::class, 'perguntar'])
        ->middleware(ReceberPergunta::class)
        // ReceberPergunta chama esta depois de conferir o tamanho.
        ->withoutMiddleware(RecusarTextoInvalido::class);
});

Route::middleware('throttle:120,1')->group(function () {
    Route::get('despesas/{despesa}/comprovante', [ComprovanteController::class, 'show']);

    // Consulta pública. Com o ETag, quem já tem a resposta atual recebe só um 304.
    Route::middleware('cache.headers:private;no_cache;etag')->group(function () {
        Route::get('despesas/total', [DashboardController::class, 'total']);
        Route::get('despesas/total/orgao', [DashboardController::class, 'totalPorOrgao']);
        Route::get('despesas/total/fornecedor', [DashboardController::class, 'totalPorFornecedor']);
        Route::get('despesas/total/mes', [DashboardController::class, 'totalPorMes']);

        Route::get('orgaos/paginado', [OrgaoController::class, 'paginated']);
        Route::get('fornecedores/paginado', [FornecedorController::class, 'paginated']);
        Route::get('despesas/paginado', [DespesaController::class, 'paginated']);

        Route::apiResource('orgaos', OrgaoController::class)->only(['index', 'show'])->parameters(['orgaos' => 'orgao']);
        Route::apiResource('fornecedores', FornecedorController::class)->only(['index', 'show'])->parameters(['fornecedores' => 'fornecedor']);
        Route::apiResource('despesas', DespesaController::class)->only(['index', 'show'])->parameters(['despesas' => 'despesa']);
    });

    // Gestão
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::put('me/senha', [AuthController::class, 'trocarSenha'])->middleware('throttle:5,1,senha');
        Route::post('logout', [AuthController::class, 'logout']);

        Route::get('auditoria', [AuditoriaController::class, 'index']);

        Route::apiResource('orgaos', OrgaoController::class)->except(['index', 'show'])->parameters(['orgaos' => 'orgao']);
        Route::apiResource('fornecedores', FornecedorController::class)->except(['index', 'show'])->parameters(['fornecedores' => 'fornecedor']);
        Route::apiResource('despesas', DespesaController::class)->except(['index', 'show'])->parameters(['despesas' => 'despesa']);
        Route::post('despesas/{despesa}/comprovante', [ComprovanteController::class, 'store']);
        Route::delete('despesas/{despesa}/comprovante', [ComprovanteController::class, 'destroy']);
    });
});
