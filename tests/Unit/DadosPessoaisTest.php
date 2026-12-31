<?php

use App\Support\DadosPessoais;

it('retira CPF, e-mail e telefone, com ou sem pontuação', function (string $texto, string $esperado) {
    expect(DadosPessoais::esconder($texto))->toBe($esperado);
})->with([
    ['Meu CPF é 529.982.247-25.', 'Meu CPF é [CPF retirado].'],
    ['52998224725 recebeu?', '[CPF retirado] recebeu?'],
    ['529 982 247 25', '[CPF retirado]'],
    ['529.982.247–25', '[CPF retirado]'],
    ['529.982.247 — 25', '[CPF retirado]'],
    ["529\u{A0}982\u{A0}247\u{A0}25", '[CPF retirado]'],
    ["529\u{200B}98224725", '[CPF retirado]'],
    ['MEI-52998224725/2026', 'MEI-[CPF retirado]/2026'],
    ['JOAO52998224725', 'JOAO[CPF retirado]'],
    ['dígito errado: 529.982.247-26', 'dígito errado: [CPF retirado]'],
    ['já mascarado: ***.982.247-**', 'já mascarado: [CPF retirado]'],
    ['ana@example.com ou (61) 99999-1234', '[e-mail retirado] ou [telefone retirado]'],
]);

it('reconhece o telefone', function (string $numero) {
    expect(DadosPessoais::esconder("Ligue {$numero} já"))->toBe('Ligue [telefone retirado] já');
})->with(['(61)999991234', '6133334444', '+5561999991234', '61 9 9999-1234', '(061) 99999-1234', '61999991234']);

it('mantém CNPJ, valores e anos, que são o assunto do portal', function (string $texto) {
    expect(DadosPessoais::esconder($texto))->toBe($texto)->and(DadosPessoais::mascararCpf($texto))->toBe($texto);
})->with([
    'CNPJ 99.999.001/0001-59', 'CNPJ 99999001000159', '12.ABC.345/01DE-35', 'mais de R$ 100.000,00 em 2025 e 2026',
    'R$ 100.000.000,00', 'acima de 1000000', 'mes 12 2025-2026', 'de 2026-01 a 2026-12', 'Contrato 123/2026',
]);

it('mascara só o CPF válido na consulta pública', function () {
    expect(DadosPessoais::mascararCpf('Ana 529.982.247-25 e 52998224725, processo 52998224726'))
        ->toBe('Ana ***.982.247-** e ***.982.247-**, processo 52998224726');
});
