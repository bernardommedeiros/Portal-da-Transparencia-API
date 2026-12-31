<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;

// Só o que difere do padrão do pacote. A documentação sai do próprio código e fica em /docs/api.
return [

    'info' => [
        'version' => '1.0.0',
        'description' => 'Consulta e gestão de despesas públicas. A consulta é aberta; criar, editar e excluir exige o token devolvido por `POST /login`. Os dados são fictícios.',
    ],

    'ui' => ['title' => 'Portal da Transparência API'],

    'renderer' => 'scalar',

    'renderers' => [
        'scalar' => [
            // A página é servida na mesma origem da API: sem proxy externo para funcionar em localhost e não enviar credenciais a terceiros.
            'proxyUrl' => null,
            'credentials' => 'same-origin',
            'hideClientButton' => true,
        ],
    ],

    // Sem o grupo "web": a página não usa sessão nem cookie. O limite existe porque montar a página lê todo o código.
    'middleware' => ['throttle:30,1,docs', RestrictedDocsAccess::class],

    // Marca com cadeado as rotas que passam por auth:sanctum.
    'security_strategy' => MiddlewareAuthSecurityStrategy::class,

];
