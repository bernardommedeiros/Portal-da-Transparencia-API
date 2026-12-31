<?php

use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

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
    $this->postJson('/api/login', ['email' => ['a@example.com'], 'password' => 'errada'])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('email');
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

it('aceita o e-mail com maiúsculas, como o teclado do celular escreve', function () {
    User::factory()->create(['email' => 'Gestor@Example.com', 'password' => 'segredo123']);

    $this->postJson('/api/login', ['email' => 'GESTOR@example.com', 'password' => 'segredo123'])
        ->assertOk()->assertJsonPath('user.email', 'gestor@example.com');
});

it('confere uma senha mesmo quando o e-mail não existe', function () {
    Hash::spy();

    $this->postJson('/api/login', ['email' => 'ninguem@example.com', 'password' => 'x'])->assertUnauthorized();

    Hash::shouldHaveReceived('make')->once();
});

it('apaga os tokens vencidos ao entrar', function () {
    $user = User::factory()->create(['password' => 'segredo123']);
    $user->createToken('app');
    $this->travel(config('sanctum.expiration') + 1)->minutes();

    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'segredo123'])->assertOk();

    expect($user->tokens()->count())->toBe(1);
});

it('troca a senha e encerra só as outras sessões', function () {
    $user = User::factory()->create(['password' => 'senha-antiga']);
    $atual = $user->createToken('app')->plainTextToken;
    $user->createToken('outro aparelho');

    $this->withToken($atual)->putJson('/api/me/senha', ['current_password' => 'errada', 'password' => 'senha-nova-1'])
        ->assertUnprocessable()->assertJsonPath('message', 'A senha atual está incorreta.');
    $this->withToken($atual)->putJson('/api/me/senha', ['current_password' => 'senha-antiga', 'password' => 'curta'])
        ->assertUnprocessable()->assertJsonValidationErrorFor('password');
    $this->withToken($atual)->putJson('/api/me/senha', ['current_password' => 'senha-antiga', 'password' => 'senha-antiga'])
        ->assertUnprocessable()->assertJsonValidationErrorFor('password');
    $this->withToken($atual)->putJson('/api/me/senha', ['current_password' => 'senha-antiga', 'password' => str_repeat('é', 40)])
        ->assertUnprocessable()->assertJsonValidationErrorFor('password');
    $this->withToken($atual)->putJson('/api/me/senha', ['current_password' => 'senha-antiga', 'password' => 'senha-nova-1'])
        ->assertNoContent();

    expect($user->tokens()->count())->toBe(1);
    $this->app['auth']->forgetGuards();
    $this->withToken($atual)->getJson('/api/me')->assertOk();
    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'senha-antiga'])->assertUnauthorized();
    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'senha-nova-1'])->assertOk();
});

it('limita tentativas de troca de senha', function () {
    $user = User::factory()->create(['password' => 'senha-antiga']);
    $token = $user->createToken('app')->plainTextToken;

    foreach (range(1, 5) as $_) {
        $this->withToken($token)->putJson('/api/me/senha', ['current_password' => 'errada', 'password' => 'senha-nova-1'])
            ->assertUnprocessable();
    }

    $this->withToken($token)->putJson('/api/me/senha', ['current_password' => 'errada', 'password' => 'senha-nova-1'])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
});

it('cria o gestor pelo terminal e depois redefine a senha', function () {
    $this->artisan('gestor:definir', ['email' => 'Ana@example.com', '--nome' => 'Ana'])
        ->expectsQuestion('Senha (vazio para gerar uma)', 'primeira-senha')
        ->doesntExpectOutputToContain('primeira-senha')
        ->assertSuccessful();
    $ana = User::sole();
    $ana->createToken('app');

    $this->artisan('gestor:definir', ['email' => 'ana@example.com'])
        ->expectsQuestion('Senha (vazio para gerar uma)', '')
        ->expectsOutputToContain('Senha: ')
        ->assertSuccessful();
    $this->artisan('gestor:definir', ['email' => 'ana@example.com'])
        ->expectsQuestion('Senha (vazio para gerar uma)', 'curta')
        ->assertFailed();

    expect(User::count())->toBe(1)
        ->and(Hash::check('primeira-senha', $ana->fresh()->password))->toBeFalse()
        ->and($ana->tokens()->count())->toBe(0);
});
