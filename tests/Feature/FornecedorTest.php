<?php

use App\Models\Despesa;
use App\Models\Fornecedor;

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
