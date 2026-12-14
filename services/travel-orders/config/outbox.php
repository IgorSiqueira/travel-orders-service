<?php

/*
| Relay do transactional outbox (ADR 0002): o processo que publica no RabbitMQ os eventos
| de Decisão gravados na tabela outbox_events (comando outbox:relay).
*/

return [
    // Quantos eventos pendentes o relay trava e publica por vez.
    'batch_size' => max(1, (int) env('OUTBOX_RELAY_BATCH_SIZE', 100)),

    // Quanto tempo (milissegundos) o relay espera antes de olhar de novo quando não há pendentes.
    'poll_interval_ms' => (int) env('OUTBOX_RELAY_POLL_INTERVAL_MS', 1000),

    // Teto (segundos) da espera crescente depois de uma falha (1 s, 2 s, 4 s… até este valor).
    'max_retry_delay_seconds' => (int) env('OUTBOX_RELAY_MAX_RETRY_DELAY_SECONDS', 30),
];
