<?php

/*
| RabbitMQ, onde o relay do outbox publica os eventos de Decisão (ADR 0002). A topologia
| (exchange, filas, deduplicação e dead-letter) é declarada pelo arquivo de definições do
| RabbitMQ (docker/rabbitmq/definitions.json na raiz do repositório), não por este serviço.
*/

return [
    // amqp://host:porta/vhost (o vhost "/" pode ficar vazio: amqp://rabbitmq:5672/).
    'url' => env('RABBITMQ_URL', 'amqp://rabbitmq:5672/'),

    // Usuário e senha ficam fora da URL, para a senha poder ter qualquer caractere.
    'user' => env('RABBITMQ_USER', 'travel'),
    'password' => env('RABBITMQ_PASSWORD', 'travel'),

    // Exchange topic dos eventos de Decisão, declarada no arquivo de definições; a routing key vem do tipo do evento.
    'exchange' => 'travel-orders',

    // Quanto tempo (segundos) esperar a confirmação (publisher confirm) de cada mensagem.
    'confirm_timeout_seconds' => (float) env('RABBITMQ_CONFIRM_TIMEOUT_SECONDS', 5),
];
