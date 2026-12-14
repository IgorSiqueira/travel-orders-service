<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Throwable;
use TravelOrders\Infrastructure\Outbox\OutboxRelay;

/**
 * Processo de longa duração do relay do outbox (ADR 0002), rodado pelo serviço
 * travel-orders-relay do compose. Publica os eventos pendentes em lotes; quando não há
 * pendentes, espera um pouco e olha de novo; quando o broker ou o banco falham, espera cada
 * vez mais (1 s, 2 s, 4 s… até o máximo configurado) antes de tentar de novo.
 */
class RelayOutboxEvents extends Command
{
    protected $signature = 'outbox:relay
        {--stop-when-empty : Para quando não houver mais eventos pendentes, em vez de esperar por novos}';

    protected $description = 'Publica no RabbitMQ os eventos de Decisão pendentes no outbox';

    private bool $stopping = false;

    public function handle(OutboxRelay $relay): int
    {
        // Parada pedida (docker compose stop): termina a passada em andamento e sai.
        $this->trap([SIGTERM, SIGINT], function (): void {
            $this->stopping = true;
        });

        $retryDelay = 0;
        while (! $this->stopping) {
            try {
                $result = $relay->relay();
            } catch (Throwable $exception) {
                // Banco fora do ar, por exemplo: o relay não cai, tenta de novo depois da espera.
                report($exception);
                $result = null;
            }

            if ($result === null || $result->failed) {
                $retryDelay = min(max(1, $retryDelay * 2), $this->maxRetryDelay());
                Sleep::for($retryDelay)->seconds();

                continue;
            }

            $retryDelay = 0;
            if ($result->morePending) {
                continue;
            }

            if ($this->option('stop-when-empty')) {
                break;
            }

            Sleep::for($this->pollInterval())->milliseconds();
        }

        return self::SUCCESS;
    }

    private function maxRetryDelay(): int
    {
        return max(1, (int) config('outbox.max_retry_delay_seconds'));
    }

    private function pollInterval(): int
    {
        return max(1, (int) config('outbox.poll_interval_ms'));
    }
}
