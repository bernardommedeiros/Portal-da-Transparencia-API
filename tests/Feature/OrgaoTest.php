<?php

use App\Models\Despesa;
use App\Models\Orgao;

it('lista e detalha sem login', function () {
    $b = Orgao::factory()->create(['name' => 'B']);
    Orgao::factory()->create(['name' => 'A']);

    $this->getJson('/api/orgaos')->assertOk()->assertJsonCount(2)
        ->assertJsonPath('0.name', 'A')
        ->assertJsonStructure([['id', 'name', 'created_at', 'updated_at']]);
    $this->getJson("/api/orgaos/{$b->id}")->assertOk()->assertJsonPath('name', 'B');
});

it('pagina no formato esperado pelo app e busca sem diferenciar maiúsculas', function () {
    Orgao::factory()->create(['name' => 'Secretaria de Obras']);
    Orgao::factory(4)->create();

    $this->getJson('/api/orgaos/paginado?per_page=2&page=2')->assertOk()
        ->assertJsonStructure(['current_page', 'data', 'last_page', 'per_page', 'total', 'from', 'to', 'links'])
        ->assertJson(['current_page' => 2, 'last_page' => 3, 'per_page' => 2, 'total' => 5, 'from' => 3, 'to' => 4]);

    $this->getJson('/api/orgaos/paginado?search=OBRAS')->assertOk()->assertJsonPath('total', 1);
    $this->getJson('/api/orgaos/paginado?per_page=1000')->assertUnprocessable();
});

it('cria, atualiza e exclui', function () {
    comoGestor();

    $id = $this->postJson('/api/orgaos', ['name' => 'Saúde'])->assertCreated()->json('id');
    $this->putJson("/api/orgaos/{$id}", ['name' => 'Saúde'])->assertOk();
    $this->putJson("/api/orgaos/{$id}", ['name' => 'Educação'])->assertOk()->assertJsonPath('name', 'Educação');
    $this->deleteJson("/api/orgaos/{$id}")->assertNoContent();

    expect(Orgao::count())->toBe(0);
});

it('valida o nome com mensagens em português', function () {
    comoGestor();
    Orgao::factory()->create(['name' => 'Saúde']);

    $this->postJson('/api/orgaos', [])->assertUnprocessable()->assertJsonPath('message', 'O campo nome é obrigatório.');
    $this->postJson('/api/orgaos', ['name' => 'Saúde'])->assertUnprocessable()
        ->assertJsonPath('message', 'Já existe um registro com este valor em nome.');
});

it('não exclui órgão com despesas', function () {
    comoGestor();
    $despesa = Despesa::factory()->create();

    $this->deleteJson("/api/orgaos/{$despesa->orgao_id}")->assertConflict();

    expect(Orgao::count())->toBe(1);
});

it('responde 404 em português, inclusive para ids fora do limite', function (string $id) {
    $this->getJson("/api/orgaos/{$id}")->assertNotFound()->assertExactJson(['message' => 'Registro não encontrado.']);
})->with(['999', '99999999999999999999999', 'abc']);
