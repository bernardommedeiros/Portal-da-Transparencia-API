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

it('grava a cor escolhida e a devolve também nas despesas', function () {
    comoGestor();

    $id = $this->postJson('/api/orgaos', ['name' => 'Secretaria de Esportes', 'cor' => 5])
        ->assertCreated()
        ->assertJsonPath('cor', 5)
        ->json('id');
    Despesa::factory()->create(['orgao_id' => $id]);

    $this->getJson('/api/despesas')->assertOk()->assertJsonPath('0.orgao.cor', 5);
});

it('recusa cor fora da paleta', function (mixed $cor) {
    comoGestor();

    $this->postJson('/api/orgaos', ['name' => 'Secretaria de Esportes', 'cor' => $cor])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cor');
})->with([0, 9, 'azul', null]);

it('sorteia formas diferentes para os oito primeiros órgãos da mesma cor', function () {
    $motivos = Orgao::factory()->count(8)->create(['cor' => 3])->pluck('motivo');

    expect($motivos->unique())->toHaveCount(8)
        ->and(Orgao::factory()->create(['cor' => 3])->motivo)->toBeBetween(0, 7);
});

it('usa a cor menos usada quando nenhuma é informada', function () {
    foreach (range(1, 7) as $cor) {
        Orgao::factory()->create(['cor' => $cor]);
    }

    expect(Orgao::factory()->create()->cor)->toBe(8);
});

it('ao trocar de cor, só troca a forma se ela já estiver em uso', function () {
    Orgao::factory()->create(['cor' => 1, 'motivo' => 4]);
    $livre = Orgao::factory()->create(['cor' => 2, 'motivo' => 6]);
    $repetido = Orgao::factory()->create(['cor' => 3, 'motivo' => 4]);
    comoGestor();

    $this->putJson("/api/orgaos/{$livre->id}", ['name' => $livre->name, 'cor' => 1])->assertOk()->assertJsonPath('motivo', 6);
    $this->putJson("/api/orgaos/{$repetido->id}", ['name' => $repetido->name, 'cor' => 1])->assertOk();

    expect($repetido->fresh()->motivo)->not->toBe(4)->not->toBe(6);
});

it('não muda a cor nem a forma quando só o nome é editado', function () {
    $orgao = Orgao::factory()->create(['cor' => 2, 'motivo' => 6]);
    comoGestor();

    $this->putJson("/api/orgaos/{$orgao->id}", ['name' => 'Outro nome'])
        ->assertOk()
        ->assertJson(['cor' => 2, 'motivo' => 6]);
});

it('busca sem diferenciar acentos', function (string $busca) {
    Orgao::factory()->create(['name' => 'Secretaria de Educação']);

    $this->getJson('/api/orgaos/paginado?search='.urlencode($busca))->assertOk()->assertJsonPath('total', 1);
})->with(['educacao', 'EDUCAÇÃO', 'educação secretaria']);
