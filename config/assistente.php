<?php

return [

    // Só funciona ligado e com GEMINI_API_KEY preenchida, em config/ai.php.
    'ativo' => (bool) env('ASSISTENTE_ATIVO', false),

    'modelo' => env('ASSISTENTE_MODELO', 'gemini-3.5-flash-lite'),

    // Inclui o que o modelo gasta "pensando" antes de escrever.
    'tokens_de_resposta' => (int) env('ASSISTENTE_TOKENS_DE_RESPOSTA', 1500),

    'limites' => [
        'visitante_minuto' => (int) env('ASSISTENTE_VISITANTE_MINUTO', 8),
        'visitante_dia' => (int) env('ASSISTENTE_VISITANTE_DIA', 60),

        // Chamadas ao Gemini que cada visitante pode provocar, para um só não gastar a cota de todos.
        'visitante_chamadas_minuto' => (int) env('ASSISTENTE_VISITANTE_CHAMADAS_MINUTO', 9),
        'visitante_chamadas_dia' => (int) env('ASSISTENTE_VISITANTE_CHAMADAS_DIA', 60),

        // Por chamada ao Gemini: uma pergunta faz até três. Ficam um pouco abaixo do plano grátis (15 e 500).
        'chamadas_minuto' => (int) env('ASSISTENTE_CHAMADAS_MINUTO', 14),
        'chamadas_dia' => (int) env('ASSISTENTE_CHAMADAS_DIA', 480),

        // A API atende poucas requisições por vez; conversas demais esperando a IA parariam o portal.
        'conversas' => (int) env('ASSISTENTE_CONVERSAS', 2),
    ],

    // Em segundos.
    'tempo' => [
        'conexao' => (int) env('ASSISTENTE_TEMPO_CONEXAO', 3),
        'chamada' => (int) env('ASSISTENTE_TEMPO_CHAMADA', 12),
        'total' => (int) env('ASSISTENTE_TEMPO_TOTAL', 25),
    ],

];
