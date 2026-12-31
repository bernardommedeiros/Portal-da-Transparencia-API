<?php

use App\Models\Despesa;
use App\Models\Orgao;
use Illuminate\Support\Facades\Route;

it('responde em português quando há mais de um erro de validação', function () {
    $this->postJson('/api/login')->assertUnprocessable()->assertJsonPath('message', 'O campo e-mail é obrigatório. (e mais 1 erro)');
    comoGestor();
    $this->postJson('/api/despesas')->assertUnprocessable()->assertJsonPath('message', 'O campo órgão é obrigatório. (e mais 4 erros)');
});

it('responde em português a método errado e a falha interna', function () {
    config(['app.debug' => false]);
    Route::get('api/quebra', fn () => throw new RuntimeException('detalhe interno'));

    $this->deleteJson('/api/despesas/total')->assertMethodNotAllowed()
        ->assertHeader('Allow')->assertExactJson(['message' => 'Esta operação não existe neste endereço.']);
    $this->getJson('/api/quebra')->assertInternalServerError()
        ->assertExactJson(['message' => 'Ocorreu um erro no servidor. Tente novamente em instantes.']);
});

it('recusa texto que o banco não guarda', function (string $texto) {
    $this->get('/api/orgaos/paginado?search='.$texto)->assertBadRequest()
        ->assertJsonPath('message', 'A requisição contém caracteres inválidos.');
})->with(['UTF-8 inválido' => 'a%FF', 'caractere nulo' => 'a%00b']);

it('responde 409 quando uma despesa entra enquanto o órgão é excluído', function () {
    comoGestor();
    $orgao = Orgao::factory()->create();
    Orgao::deleting(fn (Orgao $o) => Despesa::factory()->for($o)->create());

    $this->deleteJson("/api/orgaos/{$orgao->id}")->assertConflict();

    expect(Orgao::count())->toBe(1);
});

it('responde 409 quando dois cadastros iguais chegam juntos', function () {
    comoGestor();
    Orgao::creating(function (Orgao $o) {
        Orgao::withoutEvents(fn () => Orgao::create(['name' => $o->name, 'cor' => 1, 'motivo' => 1]));
    });

    $this->postJson('/api/orgaos', ['name' => 'Saúde'])->assertConflict()
        ->assertExactJson(['message' => 'Já existe um registro com estes dados.']);
});

it('manda cabeçalhos de segurança e evita repetir resposta que não mudou', function () {
    $etag = $this->getJson('/api/orgaos')->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy')
        ->headers->get('ETag');

    $this->getJson('/api/orgaos', ['If-None-Match' => $etag])->assertStatus(304);
    Orgao::factory()->create();
    $this->getJson('/api/orgaos', ['If-None-Match' => $etag])->assertOk()->assertJsonCount(1);
});

it('publica a documentação', function () {
    $this->get('/docs/api')->assertOk()
        ->assertSee('Scalar.createApiReference', false)
        ->assertSee('Portal da Transparência API')
        ->assertDontSee('proxy.scalar.com');
    $this->getJson('/docs/api.json')->assertOk()->assertJsonPath('info.title', 'Portal da Transparência API')
        ->assertJsonStructure(['paths' => ['/despesas/paginado', '/login', '/auditoria']]);
});
