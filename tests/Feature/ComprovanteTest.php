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

/** JPEG de 40x20 com orientação 6, fabricante e um bloco XMP, mais dados depois do fim da imagem. */
function fotoComLocalizacao(): string
{
    ob_start();
    imagejpeg(imagecreatetruecolor(40, 20));
    $jpeg = ob_get_clean();

    $fabricante = "APARELHO-SECRETO\0";
    $exif = "Exif\0\0II*\0".pack('Vv', 8, 2)
        .pack('vvVV', 0x010F, 2, strlen($fabricante), 38)
        .pack('vvVvv', 0x0112, 3, 1, 6, 0)
        .pack('V', 0).$fabricante;
    $xmp = "http://ns.adobe.com/xap/1.0/\0<GPS-SECRETO/>";
    $bloco = fn (string $dados) => "\xFF\xE1".pack('n', strlen($dados) + 2).$dados;

    $caminho = tempnam(sys_get_temp_dir(), 'comprovante');
    file_put_contents($caminho, substr($jpeg, 0, 2).$bloco($exif).$bloco($xmp).substr($jpeg, 2).'ANEXO-SECRETO');

    return $caminho;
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

it('publica a foto sem localização nem dados do aparelho, mantendo a orientação', function () {
    comoGestor();
    $despesa = Despesa::factory()->create();
    $rota = "/api/despesas/{$despesa->id}/comprovante";

    $this->post($rota, ['file' => new UploadedFile(fotoComLocalizacao(), 'foto.jpg', 'image/jpeg', test: true)])->assertCreated();
    $publicada = $this->get($rota)->assertOk()->streamedContent();

    expect($publicada)->not->toContain('APARELHO-SECRETO')->not->toContain('GPS-SECRETO')->not->toContain('ANEXO-SECRETO');
    $exif = exif_read_data('data://image/jpeg;base64,'.base64_encode($publicada));
    expect($exif['Orientation'])->toBe(6)->and($exif)->not->toHaveKey('Make');
    expect(imagesx(imagecreatefromstring($publicada)))->toBe(40);
});

it('recusa imagem corrompida', function () {
    comoGestor();
    $despesa = Despesa::factory()->create();
    $caminho = tempnam(sys_get_temp_dir(), 'comprovante');
    file_put_contents($caminho, substr(file_get_contents(fotoComLocalizacao()), 0, 60));

    $this->post("/api/despesas/{$despesa->id}/comprovante", ['file' => new UploadedFile($caminho, 'foto.jpg', 'image/jpeg', test: true)], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonPath('message', 'A imagem está corrompida. Envie outro arquivo.');
    expect(Storage::allFiles())->toBe([]);
});

it('não deixa arquivo sem dono quando a gravação falha', function () {
    comoGestor();
    $despesa = Despesa::factory()->create();
    Despesa::updating(fn () => throw new RuntimeException('falhou'));

    $this->post("/api/despesas/{$despesa->id}/comprovante", ['file' => pdf()])->assertInternalServerError();

    expect(Storage::allFiles())->toBe([]);
});

function pngComMetadados(): string
{
    ob_start();
    imagepng(imagecreatetruecolor(20, 10));
    $png = ob_get_clean();

    $chunk = function (string $tipo, string $dados): string {
        return pack('N', strlen($dados)).$tipo.$dados.pack('N', crc32($tipo.$dados));
    };

    $texto = $chunk('tEXt', "Author\0APARELHO-PNG");
    $exif = $chunk('eXIf', "II*\0\x08\0\0\0GPS-PNG");
    $tempo = $chunk('tIME', pack('nCCCCC', 2026, 12, 30, 10, 0, 0));

    $caminho = tempnam(sys_get_temp_dir(), 'comprovante');
    file_put_contents($caminho, substr($png, 0, 33).$texto.$exif.$tempo.substr($png, 33));

    return $caminho;
}

it('remove metadados de PNG, recusa PNG corrompido e retorna 404 ao excluir sem arquivo', function () {
    comoGestor();
    $despesa = Despesa::factory()->create();
    $rota = "/api/despesas/{$despesa->id}/comprovante";

    $this->deleteJson($rota)->assertNotFound();

    $this->post($rota, ['file' => new UploadedFile(pngComMetadados(), 'nota.png', 'image/png', test: true)])->assertCreated();
    $resp = $this->get($rota)->assertOk()->assertHeader('ETag')->assertHeader('Cache-Control');
    $publicada = $resp->streamedContent();
    $etag = $resp->headers->get('ETag');

    expect($publicada)->not->toContain('APARELHO-PNG')->not->toContain('GPS-PNG')->not->toContain('tEXt')->not->toContain('eXIf')->not->toContain('tIME');
    expect(imagesx(imagecreatefromstring($publicada)))->toBe(20);
    $this->get($rota, ['If-None-Match' => $etag])->assertStatus(304);

    $corrompido = tempnam(sys_get_temp_dir(), 'comprovante');
    file_put_contents($corrompido, "\x89PNG\r\n\x1a\n\x00\x00\x00\x0dIHDR");
    $this->post($rota, ['file' => new UploadedFile($corrompido, 'ruim.png', 'image/png', test: true)], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonPath('message', 'A imagem está corrompida. Envie outro arquivo.');
});
