<?php

use App\Support\Formato;

it('usa o artigo certo para cada órgão', function (string $nome, string $esperado) {
    expect(Formato::comArtigo($nome, 'd'))->toBe($esperado);
})->with(array_map(fn (string $artigo) => [substr($artigo, 3), $artigo], [
    'da Secretaria de Saúde', 'da Universidade Estadual', 'da Faculdade de Direito', 'da Fundação Cultural', 'da Agência de Águas', 'da Câmara Municipal', 'da Procuradoria-Geral',
    'da Controladoria-Geral', 'da Vice-Governadoria', 'da Autarquia de Trânsito', 'da Comissão de Ética', 'da Polícia Civil', 'da Superintendência de Obras', 'da Rede de Ensino',
    'do Gabinete', 'do Fundo de Saúde', 'do Instituto de Pesos', 'do Tribunal de Contas', 'do Programa Vida', 'do Ministério Público', 'do Departamento de Trânsito', 'do Hospital Municipal',
]));

it('junta nomes em uma lista', function () {
    expect([Formato::lista(['a']), Formato::lista(['a', 'b']), Formato::lista(['a', 'b', 'c'])])->toBe(['a', 'a e b', 'a, b e c']);
});
