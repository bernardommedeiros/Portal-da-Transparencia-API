<?php

use App\Providers\AppServiceProvider;

afterEach(function () {
    unset($_SERVER['CORS_ALLOWED_ORIGINS']);
});

it('libera só os endereços do app configurados', function () {
    $_SERVER['CORS_ALLOWED_ORIGINS'] = 'https://portal.example/, https://localhost, https://portal-*.vercel.app';
    config(['cors' => require config_path('cors.php')]);

    $this->getJson('/api/orgaos', ['Origin' => 'https://localhost'])->assertHeader('Access-Control-Allow-Origin', 'https://localhost');
    $this->getJson('/api/orgaos', ['Origin' => 'https://portal.example'])->assertHeader('Access-Control-Allow-Origin', 'https://portal.example');
    $this->getJson('/api/orgaos', ['Origin' => 'https://portal-abc123.vercel.app'])->assertHeader('Access-Control-Allow-Origin', 'https://portal-abc123.vercel.app');
    $this->getJson('/api/orgaos', ['Origin' => 'https://outro.example'])->assertHeaderMissing('Access-Control-Allow-Origin');
});

it('libera qualquer endereço quando nenhum foi configurado', function () {
    config(['cors' => require config_path('cors.php')]);

    $this->getJson('/api/orgaos', ['Origin' => 'https://outro.example'])->assertHeader('Access-Control-Allow-Origin', '*');
});

it('conta as tentativas de login por visitante atrás do proxy', function () {
    config(['app.trusted_proxies' => '*']);
    (new AppServiceProvider($this->app))->boot();

    $entrar = fn (string $ip, string $email) => $this->postJson('/api/login', ['email' => $email, 'password' => 'x'], ['X-Forwarded-For' => $ip]);

    foreach (range(1, 5) as $i) {
        // O que vem à esquerda é escrito pelo visitante e não pode zerar a contagem.
        $entrar("1.1.1.{$i}, 9.9.9.9", "user{$i}@example.com")->assertUnauthorized();
    }

    $entrar('1.1.1.6, 9.9.9.9', 'outro@example.com')->assertTooManyRequests();
    $entrar('8.8.8.8', 'outro@example.com')->assertUnauthorized();
});
