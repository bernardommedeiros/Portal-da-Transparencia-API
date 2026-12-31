<?php

use App\Support\Documento;

it('aceita documentos válidos', function (string $documento) {
    expect(Documento::valido($documento))->toBeTrue();
})->with([
    'CPF' => '529.982.247-25',
    'CNPJ numérico' => '11.222.333/0001-81',
    'CNPJ alfanumérico (exemplo da Receita Federal)' => '12.ABC.345/01DE-35',
    'minúsculas e sem máscara' => '12abc34501de35',
]);

it('recusa documentos inválidos', function (string $documento) {
    expect(Documento::valido($documento))->toBeFalse();
})->with([
    'CPF com dígito errado' => '529.982.247-26',
    'CNPJ com dígito errado' => '11.222.333/0001-82',
    'alfanumérico com dígito errado' => '12.ABC.345/01DE-36',
    'dígitos repetidos' => '111.111.111-11',
    'tamanho errado' => '123',
    'letra no CPF' => '52998224A25',
    'vazio' => '',
]);

it('formata com máscara', function () {
    expect(Documento::formatar('52998224725'))->toBe('529.982.247-25')
        ->and(Documento::formatar('12ABC34501DE35'))->toBe('12.ABC.345/01DE-35');
});

it('esconde o CPF e mantém o CNPJ', function (string $documento, string $publico) {
    expect(Documento::esconderCpf($documento))->toBe($publico);
})->with([
    ['123.456.789-09', '***.456.789-**'], ['12345678909', '***.456.789-**'],
    ['11.222.333/0001-81', '11.222.333/0001-81'], ['12ABC34501DE35', '12.ABC.345/01DE-35'],
]);
