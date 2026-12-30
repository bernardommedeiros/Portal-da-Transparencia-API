<?php

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    // Endereços do app separados por vírgula; aceita "*" como curinga. Sem valor, libera todos.
    'allowed_origins' => array_values(array_filter(array_map(
        fn (string $origem) => rtrim(trim($origem), '/'),
        explode(',', (string) env('CORS_ALLOWED_ORIGINS')),
    ))) ?: ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    // O navegador guarda a autorização por 2 horas, em vez de perguntar a cada requisição.
    'max_age' => 7200,

    // O app se identifica por token no cabeçalho, sem cookies.
    'supports_credentials' => false,

];
