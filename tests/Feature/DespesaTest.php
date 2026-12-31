<?php

use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Orgao;
use App\Support\Documento;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;

it('lista com órgão e fornecedor no formato esperado pelo app', function () {
    Despesa::factory()->create(['valor' => 1500]);

    $this->getJson('/api/despesas')->assertOk()
        ->assertJsonPath('0.valor', '1500.00')
        ->assertJsonPath('0.comprovante_path', null)
        ->assertJsonStructure([['id', 'orgao_id', 'fornecedor_id', 'descricao', 'valor', 'comprovante_mime', 'data_despesa', 'created_at', 'orgao' => ['id', 'name'], 'fornecedor' => ['id', 'name', 'document']]]);
});

it('cria com ids em texto, como o app envia, e atualiza', function () {
    comoGestor();
    $dados = [
        'orgao_id' => (string) Orgao::factory()->create()->id,
        'fornecedor_id' => (string) Fornecedor::factory()->create()->id,
        'descricao' => 'Compra',
        'valor' => '1000.5',
        'data_despesa' => '2024-03-01',
    ];

    $resposta = $this->postJson('/api/despesas', $dados)->assertCreated()
        ->assertJsonPath('valor', '1000.50')
        ->assertJsonPath('data_despesa', '2024-03-01')
        ->assertJsonPath('orgao_id', (int) $dados['orgao_id'])
        ->assertJsonStructure(['orgao', 'fornecedor']);

    $outro = Orgao::factory()->create();
    $this->putJson("/api/despesas/{$resposta->json('id')}", [...$dados, 'orgao_id' => $outro->id, 'data_despesa' => '2024-02-29'])
        ->assertOk()->assertJsonPath('data_despesa', '2024-02-29')->assertJsonPath('orgao.id', $outro->id);
    $this->deleteJson("/api/despesas/{$resposta->json('id')}")->assertNoContent();
});

it('recusa dados inválidos', function (string $campo, mixed $valor) {
    comoGestor();
    $dados = Despesa::factory()->make()->toArray();

    $this->postJson('/api/despesas', [...$dados, $campo => $valor])
        ->assertUnprocessable()->assertJsonValidationErrorFor($campo);
})->with([
    ['orgao_id', 999999], ['fornecedor_id', 'abc'], ['descricao', ''],
    ['valor', 0], ['valor', -5], ['valor', '1.555'], ['valor', '1.500,00'], ['valor', '99999999999999'],
    ['data_despesa', null], ['data_despesa', '01/03/2024'], ['data_despesa', '2023-02-29'], ['data_despesa', '0024-03-01'],
]);

it('combina filtros', function () {
    $alvo = Despesa::factory()->create(['valor' => 500]);
    Despesa::factory()->for($alvo->orgao)->create(['valor' => 5000]);
    Despesa::factory()->create(['valor' => 500]);

    $this->getJson("/api/despesas/paginado?orgao_id={$alvo->orgao_id}&valor_min=100&valor_max=500")
        ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $alvo->id);
    $this->getJson("/api/despesas/paginado?fornecedor_id={$alvo->fornecedor_id}")->assertJsonPath('total', 1);
    $this->getJson('/api/despesas/paginado?valor_max=0')->assertJsonPath('total', 0);
});

it('soma os gastos por órgão e por fornecedor como número', function () {
    $orgao = Orgao::factory()->create();
    Despesa::factory()->for($orgao)->create(['valor' => 100.25]);
    Despesa::factory()->for($orgao)->create(['valor' => 200.50]);
    Despesa::factory()->create(['valor' => 50.75]);

    $this->getJson('/api/despesas/total/orgao')->assertOk()->assertJsonCount(2)
        ->assertJsonPath('0.orgao.name', $orgao->name)
        ->assertJsonPath('0.total', 300.75);
    $this->getJson('/api/despesas/total/fornecedor')->assertOk()->assertJsonCount(3)
        ->assertJsonPath('0.total', 200.5)
        ->assertJsonStructure([['fornecedor' => ['id', 'name'], 'total']]);
});

it('põe um gasto antigo cadastrado hoje no mês em que ele aconteceu', function () {
    comoGestor();
    $recente = Despesa::factory()->create(['valor' => 10, 'data_despesa' => '2025-06-15']);
    Despesa::factory()->create(['valor' => 20.5, 'data_despesa' => '2024-03-31']);
    $dados = Despesa::factory()->make(['valor' => 100.25, 'data_despesa' => '2024-03-01'])->toArray();
    $antigo = $this->postJson('/api/despesas', $dados)->assertCreated()->json('id');

    $this->getJson("/api/despesas/{$antigo}")->assertJsonPath('data_despesa', '2024-03-01');
    $this->getJson('/api/despesas')->assertJsonPath('0.id', $recente->id)->assertJsonPath('2.id', $antigo);
    $this->getJson('/api/despesas/paginado')->assertJsonPath('data.0.id', $recente->id)->assertJsonPath('data.2.id', $antigo);
    $this->getJson('/api/despesas/total/mes')->assertOk()->assertExactJson([
        ['mes' => '2024-03', 'total' => 120.75, 'quantidade' => 2],
        ['mes' => '2025-06', 'total' => 10, 'quantidade' => 1],
    ]);
});

it('aceita o dia de hoje no Brasil e recusa o seguinte', function () {
    comoGestor();
    // 1h de 1º de maio em UTC ainda é 30 de abril em Brasília.
    $this->travelTo('2026-05-01 01:00:00');
    $dados = Despesa::factory()->make()->toArray();

    $this->postJson('/api/despesas', [...$dados, 'data_despesa' => '2026-04-30'])->assertCreated();
    $this->postJson('/api/despesas', [...$dados, 'data_despesa' => '2026-05-01'])
        ->assertUnprocessable()->assertJsonPath('message', 'O campo data da despesa não pode ser uma data futura.');
});

it('dá às despesas que já existiam o dia do cadastro no Brasil', function () {
    $indices = require database_path('migrations/2026_12_31_000001_add_performance_indexes.php');
    $migracao = require database_path('migrations/2026_12_30_000003_add_data_despesa_to_despesas.php');
    $despesa = Despesa::factory()->create();
    $indices->down();
    $migracao->down();
    DB::table('despesas')->where('id', $despesa->id)->update(['created_at' => '2026-05-01 01:00:00']);
    $migracao->up();
    $indices->up();

    $this->getJson("/api/despesas/{$despesa->id}")->assertJsonPath('data_despesa', '2026-04-30');
});

it('gera dados de demonstração válidos e não duplica', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Despesa::count())->toBe(120)->and(Orgao::count())->toBe(8);
    Fornecedor::all()->each(fn ($f) => expect(Documento::valido($f->document))->toBeTrue());
});

it('busca em descrição, órgão e fornecedor, exigindo todas as palavras', function () {
    $saude = Orgao::factory()->create(['name' => 'Secretaria de Saúde']);
    $med = Fornecedor::factory()->create(['name' => 'MedVida', 'document' => '11222333000181']);
    $alvo = Despesa::factory()->for($saude)->for($med)->create(['descricao' => 'Medicação básica']);
    Despesa::factory()->for($saude)->create(['descricao' => 'Desconto de 50%']);

    $achados = fn (string $busca) => $this->getJson('/api/despesas/paginado?search='.urlencode($busca))->assertOk()->json('data.*.id');

    expect($achados('medicacao'))->toBe([$alvo->id])
        ->and($achados('  MEDICAÇÃO   saude medvida '))->toBe([$alvo->id])
        ->and($achados('11.222.333/0001-81'))->toBe([$alvo->id])
        ->and($achados('11222333'))->toBe([$alvo->id])
        ->and($achados('medicacao educacao'))->toBe([])
        ->and($achados('saúde'))->toHaveCount(2)
        ->and($achados('0%'))->toHaveCount(1);
});

it('filtra por período e comprovante e ordena', function () {
    $a = Despesa::factory()->create(['valor' => 300, 'data_despesa' => '2025-01-31']);
    $b = Despesa::factory()->create(['valor' => 100, 'data_despesa' => '2025-02-01']);
    $c = Despesa::factory()->create(['valor' => 200, 'data_despesa' => '2025-02-28']);
    $b->forceFill(['comprovante_path' => 'comprovantes/x.pdf', 'comprovante_mime' => 'application/pdf'])->save();

    $ids = fn (string $filtro) => $this->getJson("/api/despesas/paginado?{$filtro}")->assertOk()->json('data.*.id');

    expect($ids('data_inicio=2025-02-01&data_fim=2025-02-28'))->toBe([$c->id, $b->id])
        ->and($ids('data_fim=2025-01-31'))->toBe([$a->id])
        ->and($ids('comprovante=sim'))->toBe([$b->id])
        ->and($ids('comprovante=nao'))->toBe([$c->id, $a->id])
        ->and($ids('ordem=antiga'))->toBe([$a->id, $b->id, $c->id])
        ->and($ids('ordem=maior'))->toBe([$a->id, $c->id, $b->id])
        ->and($ids('ordem=menor'))->toBe([$b->id, $c->id, $a->id]);

    foreach (['ordem=nome', 'comprovante=talvez', 'data_inicio=01/02/2025', 'valor_min=-1', 'valor_min=500&valor_max=100', 'data_inicio=2025-03-01&data_fim=2025-02-01', 'orgao_id=-1', 'fornecedor_id=0'] as $invalido) {
        $this->getJson("/api/despesas/paginado?{$invalido}")->assertUnprocessable();
    }
    $this->getJson('/api/despesas/paginado?valor_min=500&valor_max=100')
        ->assertUnprocessable()->assertJsonPath('message', 'O campo valor máximo deve ser maior ou igual a 500.');
    $this->getJson('/api/despesas/paginado?valor_min=abc&valor_max=100')
        ->assertUnprocessable()->assertJsonMissingValidationErrors(['valor_max']);
});

it('aplica os filtros aos totais', function () {
    Despesa::factory()->create(['valor' => 100.10, 'data_despesa' => '2025-01-10']);
    $alvo = Despesa::factory()->create(['valor' => 50.20, 'data_despesa' => '2025-02-10']);

    $this->getJson('/api/despesas/total')->assertExactJson(['total' => 150.3, 'quantidade' => 2]);
    $this->getJson('/api/despesas/total?data_inicio=2025-02-01')->assertExactJson(['total' => 50.2, 'quantidade' => 1]);
    $this->getJson('/api/despesas/total?valor_min=1000')->assertExactJson(['total' => 0, 'quantidade' => 0]);
    $this->getJson('/api/despesas/total/orgao?data_inicio=2025-02-01')->assertJsonCount(1)
        ->assertJsonPath('0.orgao.id', $alvo->orgao_id)->assertJsonPath('0.quantidade', 1);
    $this->getJson('/api/despesas/total/mes?data_inicio=2025-02-01')->assertJsonCount(1)->assertJsonPath('0.mes', '2025-02');
});
