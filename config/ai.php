<?php

// O pacote traz vários provedores; o portal usa só este. As outras opções ficam com o padrão do pacote.
return [
    'default' => 'gemini',

    'providers' => [
        'gemini' => [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY'),
        ],
    ],
];
