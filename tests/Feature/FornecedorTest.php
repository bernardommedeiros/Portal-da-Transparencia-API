<?php

use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Orgao;
use App\Models\User;

it('grava sem máscara, exibe com máscara e aceita CNPJ alfanumérico', function () {
    comoGestor();

    $this->postJson('/api/fornecedores', ['name' => 'Nova Ltda', 'document' => '12.abc.345/01de-35'])
        ->assertCreated()
        ->assertJsonPath('document', '12.ABC.345/01DE-35');

    $this->assertDatabaseHas('fornecedores', ['document' => '12ABC34501DE35']);
});

it('detecta documento repetido com ou sem máscara', function () {
    comoGestor();
    $fornecedor = Fornecedor::factory()->create(['document' => '11222333000181']);

    $this->postJson('/api/fornecedores', ['name' => 'Outra', 'document' => '11.222.333/0001-81'])
        ->assertUnprocessable()->assertJsonValidationErrorFor('document');
    $this->putJson("/api/fornecedores/{$fornecedor->id}", ['name' => 'Renomeada', 'document' => '11.222.333/0001-81'])
        ->assertOk()->assertJsonPath('name', 'Renomeada');
});

it('recusa documento inválido', function (mixed $documento) {
    comoGestor();

    $this->postJson('/api/fornecedores', ['name' => 'X', 'document' => $documento])
        ->assertUnprocessable()->assertJsonValidationErrorFor('document');
})->with(['11.222.333/0001-82', '111', null, [['lista']], 11222333000181]);

it('busca por nome e por documento com máscara', function () {
    Fornecedor::factory()->create(['name' => 'Alfa', 'document' => '11222333000181']);
    Fornecedor::factory()->create(['name' => 'Beta', 'document' => '12ABC34501DE35']);

    $this->getJson('/api/fornecedores/paginado?search=alf')->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Alfa');
    $this->getJson('/api/fornecedores/paginado?search='.urlencode('12.abc'))->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Beta');
});

it('exclui só quando não há despesas', function () {
    comoGestor();
    $livre = Fornecedor::factory()->create();
    $despesa = Despesa::factory()->create();

    $this->deleteJson("/api/fornecedores/{$livre->id}")->assertNoContent();
    $this->deleteJson("/api/fornecedores/{$despesa->fornecedor_id}")->assertConflict();
});

it('trata curingas e pontuação da busca como texto', function (string $busca) {
    Fornecedor::factory(3)->create(['name' => 'Alfa']);

    $this->getJson('/api/fornecedores/paginado?search='.urlencode($busca))->assertOk()->assertJsonPath('total', 0);
})->with(['%', '_', '-', '.', '/', '\\', "'"]);

it('esconde o CPF de quem não tem login, em todas as consultas públicas', function () {
    $pessoa = Fornecedor::factory()->create(['document' => '12345678909']);
    $despesa = Despesa::factory()->for($pessoa)->create();
    $rotas = [
        '/api/fornecedores' => '0.document',
        '/api/fornecedores/paginado' => 'data.0.document',
        "/api/fornecedores/{$pessoa->id}" => 'document',
        '/api/despesas' => '0.fornecedor.document',
        '/api/despesas/paginado' => 'data.0.fornecedor.document',
        "/api/despesas/{$despesa->id}" => 'fornecedor.document',
        '/api/despesas/total/fornecedor' => '0.fornecedor.document',
    ];

    foreach ($rotas as $rota => $campo) {
        $this->getJson($rota)->assertOk()->assertJsonPath($campo, '***.456.789-**');
    }
    $this->getJson('/api/fornecedores', ['Authorization' => 'Bearer invalido'])->assertJsonPath('0.document', '***.456.789-**');

    comoGestor();
    foreach ($rotas as $rota => $campo) {
        $this->getJson($rota)->assertOk()->assertJsonPath($campo, '123.456.789-09');
    }
});

it('mostra o CPF a quem manda um token válido numa rota pública', function () {
    Fornecedor::factory()->create(['document' => '12345678909']);
    $token = User::factory()->create()->createToken('app')->plainTextToken;

    $this->getJson('/api/fornecedores', ['Authorization' => "Bearer {$token}"])->assertJsonPath('0.document', '123.456.789-09');
});

it('não deixa descobrir o CPF pela busca pública', function () {
    $pessoa = Fornecedor::factory()->create(['name' => 'Ana', 'document' => '12345678909']);
    Despesa::factory()->for($pessoa)->create(['descricao' => 'Palestra']);
    $total = fn (string $rota) => $this->getJson($rota.'?search=123')->assertOk()->json('total');

    expect($total('/api/fornecedores/paginado'))->toBe(0)->and($total('/api/despesas/paginado'))->toBe(0);

    comoGestor();
    expect($total('/api/fornecedores/paginado'))->toBe(1)->and($total('/api/despesas/paginado'))->toBe(1);
});

it('não revela pela busca os dígitos de um CPF escrito com sinais incomuns', function (string $cpf) {
    $pessoa = Fornecedor::factory()->create(['name' => "Ana Souza {$cpf}, sala 77", 'document' => '11222333000181']);
    Despesa::factory()->for($pessoa)->for(Orgao::factory()->create(['name' => 'Gabinete']))->create(['descricao' => "Diária {$cpf}, nota 4821"]);
    $total = fn (string $rota, string $busca) => $this->getJson("/api/{$rota}/paginado?search=".urlencode($busca))->assertOk()->json('total');

    foreach (['529', '982', '247', '25', mb_substr($cpf, 0, 3), $cpf] as $busca) {
        expect([$total('fornecedores', "ana {$busca}"), $total('despesas', "diaria {$busca}")])->toBe([0, 0]);
    }
    expect([$total('fornecedores', 'ana 77'), $total('despesas', 'diaria 4821')])->toBe([1, 1]);
})->with(['529.982.247/25', "529\u{A0}982\u{A0}247\u{A0}25", "529\u{2007}982\u{2007}247\u{2007}25", "529\u{85}982\u{85}247\u{85}25", "529\u{2011}982\u{2011}247\u{2212}25",
    "529\u{200B}98224725", '５２９.９８２.２４７-２５', '5 2 9 9 8 2 2 4 7 2 5']);

it('esconde de quem não tem login o CPF escrito em nome ou descrição', function () {
    $orgao = Orgao::factory()->create(['name' => 'Gabinete 52998224725']);
    $pessoa = Fornecedor::factory()->create(['name' => 'Ana Souza 529.982.247-25', 'document' => '11222333000181']);
    $despesa = Despesa::factory()->for($pessoa)->for($orgao)->create(['descricao' => 'Palestra de 529 982 247 25, nota 4821']);

    $rotas = ['/api/orgaos', '/api/fornecedores', '/api/fornecedores/paginado', "/api/fornecedores/{$pessoa->id}", '/api/despesas',
        '/api/despesas/paginado', "/api/despesas/{$despesa->id}", '/api/despesas/total/orgao', '/api/despesas/total/fornecedor'];

    foreach ($rotas as $rota) {
        expect(preg_replace('/[ .-]/', '', $this->getJson($rota)->assertOk()->content()))->not->toContain('52998224725');
    }
    $this->getJson("/api/despesas/{$despesa->id}")
        ->assertJsonPath('descricao', 'Palestra de ***.982.247-**, nota 4821')
        ->assertJsonPath('orgao.name', 'Gabinete ***.982.247-**')
        ->assertJsonPath('fornecedor.name', 'Ana Souza ***.982.247-**');

    $total = fn (string $rota, string $busca) => $this->getJson("/api/{$rota}/paginado?search=".urlencode($busca))->assertOk()->json('total');

    foreach (['529', '982.247', '529.982.247-25', '52998224725', '247 25', 'ana 5299'] as $busca) {
        expect([$total('orgaos', $busca), $total('fornecedores', $busca), $total('despesas', $busca)])->toBe([0, 0, 0]);
    }
    expect($total('despesas', '4821'))->toBe(1)->and($total('fornecedores', 'ana'))->toBe(1);

    comoGestor();
    $this->getJson("/api/despesas/{$despesa->id}")->assertJsonPath('fornecedor.name', 'Ana Souza 529.982.247-25');
    expect($total('fornecedores', '529.982'))->toBe(1)->and($total('orgaos', '5299'))->toBe(1)->and($total('despesas', '982'))->toBe(1);
});
