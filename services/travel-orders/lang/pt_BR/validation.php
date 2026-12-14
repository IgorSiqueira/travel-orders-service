<?php

/*
| Mensagens de validação em português do Brasil.
| Acrescente aqui as regras e os nomes de campo que a API passar a usar.
*/

return [
    'accepted' => 'O campo :attribute precisa ser aceito.',
    'after' => 'O campo :attribute deve ser uma data posterior a :date.',
    'after_or_equal' => 'O campo :attribute deve ser uma data igual ou posterior a :date.',
    'array' => 'O campo :attribute deve ser uma lista.',
    'before' => 'O campo :attribute deve ser uma data anterior a :date.',
    'before_or_equal' => 'O campo :attribute deve ser uma data igual ou anterior a :date.',
    'between' => [
        'numeric' => 'O campo :attribute deve estar entre :min e :max.',
        'string' => 'O campo :attribute deve ter entre :min e :max caracteres.',
        'array' => 'O campo :attribute deve ter entre :min e :max itens.',
    ],
    'boolean' => 'O campo :attribute deve ser verdadeiro ou falso.',
    'date' => 'O campo :attribute deve ser uma data válida.',
    'date_format' => 'O campo :attribute deve estar no formato :format.',
    'email' => 'O campo :attribute deve ser um e-mail válido.',
    'enum' => 'O valor informado em :attribute não é permitido.',
    'exists' => 'O valor informado em :attribute não existe.',
    'in' => 'O valor informado em :attribute não é permitido.',
    'integer' => 'O campo :attribute deve ser um número inteiro.',
    'iso8601_with_timezone' => 'O campo :attribute deve ser uma data e hora no formato ISO 8601 com fuso horário, como 2027-01-15T09:30:00-03:00.',
    'max' => [
        'numeric' => 'O campo :attribute não pode ser maior que :max.',
        'string' => 'O campo :attribute não pode ter mais de :max caracteres.',
        'array' => 'O campo :attribute não pode ter mais de :max itens.',
    ],
    'min' => [
        'numeric' => 'O campo :attribute deve ser no mínimo :min.',
        'string' => 'O campo :attribute deve ter no mínimo :min caracteres.',
        'array' => 'O campo :attribute deve ter no mínimo :min itens.',
    ],
    'nullable' => 'O campo :attribute pode ser nulo.',
    'numeric' => 'O campo :attribute deve ser um número.',
    'prohibited' => 'O campo :attribute não pode ser enviado.',
    'required' => 'O campo :attribute é obrigatório.',
    'string' => 'O campo :attribute deve ser um texto.',
    'uuid' => 'O campo :attribute deve ser um UUID válido.',

    'custom' => [
        'destination_id' => [
            'exists' => 'O Destino informado não está no Catálogo de Destinos.',
        ],
        // Regras do agregado Pedido de Viagem, traduzidas para erro de campo em App\Http\TravelOrderRuleViolationMapper.
        'departure_at' => [
            'in_the_future' => 'A Ida deve ser no futuro.',
        ],
        'return_at' => [
            'after_departure' => 'A Volta deve ser posterior à Ida.',
        ],
        // Faixas de datas da listagem de Pedidos de Viagem (App\Http\Requests\ListTravelOrdersRequest).
        'created_to' => [
            'after_start' => 'A data final da criação não pode ser anterior à data inicial.',
        ],
        'travel_to' => [
            'after_start' => 'A data final do período da viagem não pode ser anterior à data inicial.',
        ],
    ],

    'attributes' => [],
];
