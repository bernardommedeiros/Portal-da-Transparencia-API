<?php

use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Orgao;
use App\Models\User;

it('faz login, consulta o usuário e invalida o token no logout', function () {
    $user = User::factory()->create(['password' => 'segredo123']);

    $token = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'segredo123'])
        ->assertOk()
        ->assertJsonPath('user.email', $user->email)
        ->assertJsonMissingPath('user.password')
        ->json('token');

    $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('id', $user->id);
    $this->withToken($token)->postJson('/api/logout')->assertNoContent();

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
});

it('recusa credenciais incorretas', function () {
    $user = User::factory()->create();

    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'errada'])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Credenciais incorretas.');
});

it('recusa token expirado', function () {
    $token = User::factory()->create()->createToken('app')->plainTextToken;

    $this->travel(config('sanctum.expiration') + 1)->minutes();

    $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
});

it('limita tentativas de login', function () {
    foreach (range(1, 5) as $_) {
        $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'x'])->assertUnauthorized();
    }

    $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'x'])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
});

it('não conta a consulta pública como tentativa de login', function () {
    foreach (range(1, 6) as $_) {
        $this->getJson('/api/orgaos')->assertOk();
    }

    $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'x'])->assertUnauthorized();
});

it('exige login em todas as rotas de escrita', function (string $metodo, string $rota) {
    $despesa = Despesa::factory()->create();
    $rota = strtr($rota, ['{o}' => $despesa->orgao_id, '{f}' => $despesa->fornecedor_id, '{d}' => $despesa->id]);

    // Sem header Accept: a resposta deve ser JSON mesmo assim.
    $this->call($metodo, "/api/{$rota}")
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Faça login para realizar esta ação.']);

    expect([Orgao::count(), Fornecedor::count(), Despesa::count()])->toBe([1, 1, 1]);
})->with([
    ['POST', 'orgaos'], ['PUT', 'orgaos/{o}'], ['DELETE', 'orgaos/{o}'],
    ['POST', 'fornecedores'], ['PUT', 'fornecedores/{f}'], ['DELETE', 'fornecedores/{f}'],
    ['POST', 'despesas'], ['PUT', 'despesas/{d}'], ['DELETE', 'despesas/{d}'],
    ['POST', 'despesas/{d}/comprovante'], ['DELETE', 'despesas/{d}/comprovante'],
]);
