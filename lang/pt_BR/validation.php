<?php

return [
    'between' => ['numeric' => 'O campo :attribute deve estar entre :min e :max.'],
    'decimal' => 'O campo :attribute deve ser um número com até duas casas decimais.',
    'email' => 'Informe um e-mail válido.',
    'exists' => 'O registro informado em :attribute não existe.',
    'file' => 'O campo :attribute deve ser um arquivo.',
    'gt' => ['numeric' => 'O campo :attribute deve ser maior que :value.'],
    'integer' => 'O campo :attribute deve ser um número inteiro.',
    'max' => [
        'file' => 'O arquivo deve ter no máximo 5 MB.',
        'numeric' => 'O campo :attribute deve ser no máximo :max.',
        'string' => 'O campo :attribute deve ter no máximo :max caracteres.',
    ],
    'mimes' => 'O arquivo deve ser PDF, JPG ou PNG.',
    'min' => ['numeric' => 'O campo :attribute deve ser no mínimo :min.'],
    'required' => 'O campo :attribute é obrigatório.',
    'string' => 'O campo :attribute deve ser um texto.',
    'unique' => 'Já existe um registro com este valor em :attribute.',
    'uploaded' => 'Não foi possível enviar o arquivo. O limite é de 5 MB.',

    'attributes' => [
        'descricao' => 'descrição',
        'document' => 'documento',
        'email' => 'e-mail',
        'file' => 'arquivo',
        'fornecedor_id' => 'fornecedor',
        'name' => 'nome',
        'orgao_id' => 'órgão',
        'page' => 'página',
        'password' => 'senha',
        'per_page' => 'itens por página',
        'search' => 'busca',
        'valor' => 'valor',
        'valor_max' => 'valor máximo',
        'valor_min' => 'valor mínimo',
    ],
];
