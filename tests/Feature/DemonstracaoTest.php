<?php

use App\Models\Auditoria;
use App\Models\Despesa;
use App\Models\Fornecedor;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake());

it('cria a demonstração com comprovantes que abrem, sem duplicar', function () {
    $this->seed(DatabaseSeeder::class);
    $com = Despesa::whereNotNull('comprovante_path')->count();

    expect($com)->toBeGreaterThan(80)->toBeLessThan(120)->and(Auditoria::count())->toBe(0);
    foreach (['application/pdf', 'image/png'] as $tipo) {
        $despesa = Despesa::where('comprovante_mime', $tipo)->firstOrFail();
        $arquivo = $this->get("/api/despesas/{$despesa->id}/comprovante")->assertOk()->assertHeader('Content-Type', $tipo)->streamedContent();
        expect((new finfo(FILEINFO_MIME_TYPE))->buffer($arquivo))->toBe($tipo);
    }

    $this->artisan('demo:comprovantes')->expectsOutputToContain('criados: 0.')->assertSuccessful();
    expect(Storage::allFiles())->toHaveCount($com);
});

it('usa uma foto em cada uma das oito maiores despesas', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Despesa::orderByDesc('valor')->limit(8)->pluck('comprovante_mime')->unique()->all())->toBe(['image/png']);
});

it('não põe recibo em despesa cadastrada ou editada por um gestor', function () {
    $this->seed(DemoSeeder::class);
    comoGestor();
    $ficticio = Fornecedor::firstOrFail();
    $nova = Despesa::factory()->for($ficticio)->create();
    $editada = Despesa::orderBy('id')->firstOrFail();
    $editada->update(['descricao' => 'Corrigida']);
    $deFora = Despesa::withoutEvents(fn () => Despesa::factory()->create());

    $this->artisan('demo:comprovantes')->assertSuccessful();

    expect(Despesa::whereKey([$nova->id, $editada->id, $deFora->id])->whereNotNull('comprovante_path')->count())->toBe(0)
        ->and(Despesa::whereNotNull('comprovante_path')->count())->toBeGreaterThan(80);
});

it('inicia mesmo quando o armazenamento falha', function () {
    Storage::shouldReceive('put')->andReturnFalse();

    $this->seed(DatabaseSeeder::class);

    expect(Despesa::count())->toBe(120)->and(Despesa::whereNotNull('comprovante_path')->count())->toBe(0);
});
