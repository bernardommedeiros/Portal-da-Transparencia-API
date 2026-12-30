<?php

use App\Models\Auditoria;
use App\Models\Despesa;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('registra quem criou, editou e excluiu, com o que mudou', function () {
    Sanctum::actingAs(User::factory()->create(['name' => 'Ana']));

    $id = $this->postJson('/api/orgaos', ['name' => 'Saúde', 'cor' => 3])->json('id');
    $this->putJson("/api/orgaos/{$id}", ['name' => 'Saúde e Bem-estar']);
    $this->putJson("/api/orgaos/{$id}", ['name' => 'Saúde e Bem-estar']);
    $this->deleteJson("/api/orgaos/{$id}");

    $this->getJson("/api/auditoria?tipo=orgao&registro_id={$id}")->assertOk()
        ->assertJsonPath('total', 3)
        ->assertJsonPath('data.*.acao', ['excluiu', 'editou', 'criou'])
        ->assertJsonPath('data.0.usuario', 'Ana')
        ->assertJsonPath('data.0.antes.name', 'Saúde e Bem-estar')
        ->assertJsonPath('data.0.depois', null)
        ->assertJsonPath('data.1.antes', ['name' => 'Saúde'])
        ->assertJsonPath('data.1.depois', ['name' => 'Saúde e Bem-estar'])
        ->assertJsonPath('data.2.depois.cor', 3);
});

it('registra a troca de comprovante', function () {
    Storage::fake();
    comoGestor();
    $despesa = Despesa::factory()->create();

    $caminho = $this->post("/api/despesas/{$despesa->id}/comprovante", ['file' => UploadedFile::fake()->image('nota.png')])->json('comprovante_path');

    $this->getJson('/api/auditoria?tipo=despesa')->assertJsonPath('data.0.depois.comprovante_path', $caminho);
});

it('não grava a alteração se a auditoria falhar', function () {
    Auditoria::creating(fn () => throw new RuntimeException('falhou'));

    expect(fn () => Orgao::factory()->create())->toThrow(RuntimeException::class)
        ->and(Orgao::count())->toBe(0);
});

it('só mostra a auditoria a quem fez login', function () {
    $this->getJson('/api/auditoria')->assertUnauthorized();
    comoGestor();
    $this->getJson('/api/auditoria?tipo=usuario')->assertUnprocessable();
});
