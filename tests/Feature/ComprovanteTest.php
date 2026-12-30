<?php

use App\Models\Despesa;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake());

function pdf(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4\n%%EOF");
}

/** Arquivo real: o fake deduz o tipo pelo nome e não testaria a detecção pelo conteúdo. */
function htmlComoPdf(): UploadedFile
{
    $caminho = tempnam(sys_get_temp_dir(), 'comprovante');
    file_put_contents($caminho, '<!DOCTYPE html><html><script>alert(1)</script></html>');

    return new UploadedFile($caminho, 'x.pdf', 'application/pdf', test: true);
}

it('envia, exibe, substitui e remove', function () {
    comoGestor();
    $despesa = Despesa::factory()->create();
    $rota = "/api/despesas/{$despesa->id}/comprovante";

    $this->getJson($rota)->assertNotFound();

    $primeiro = $this->post($rota, ['file' => pdf()])->assertCreated()
        ->assertJsonPath('comprovante_mime', 'application/pdf')->json('comprovante_path');
    $this->get($rota)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');

    $segundo = $this->post($rota, ['file' => UploadedFile::fake()->image('foto.jpg')])->assertCreated()->json('comprovante_path');
    Storage::assertMissing($primeiro);
    Storage::assertExists($segundo);

    $this->delete($rota)->assertNoContent();
    Storage::assertMissing($segundo);
    expect($despesa->fresh()->comprovante_path)->toBeNull();
});

it('apaga o arquivo ao excluir a despesa', function () {
    comoGestor();
    $despesa = Despesa::factory()->create();
    $caminho = $this->post("/api/despesas/{$despesa->id}/comprovante", ['file' => pdf()])->json('comprovante_path');

    $this->delete("/api/despesas/{$despesa->id}")->assertNoContent();

    Storage::assertMissing($caminho);
});

it('recusa tipo ou tamanho não permitido', function (Closure $arquivo) {
    comoGestor();
    $despesa = Despesa::factory()->create();

    $this->post("/api/despesas/{$despesa->id}/comprovante", ['file' => $arquivo()], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrorFor('file');
})->with([
    'HTML disfarçado de PDF' => [fn () => htmlComoPdf()],
    'maior que 5 MB' => [fn () => UploadedFile::fake()->create('g.pdf', 5121, 'application/pdf')],
]);
