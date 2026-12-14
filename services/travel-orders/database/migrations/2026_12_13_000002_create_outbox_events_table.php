<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Transactional outbox (ADR 0002): eventos gravados na mesma transação da Decisão que os
     * gerou, à espera de o relay publicá-los no RabbitMQ.
     *
     * O relay lê os pendentes em lotes, na ordem de gravação, com
     * `WHERE published_at IS NULL ORDER BY id ... FOR UPDATE SKIP LOCKED`, e só marca
     * `published_at` depois da confirmação do RabbitMQ.
     */
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $table) {
            $table->id()->comment('Ordem de gravação');
            $table->uuid('event_id')->unique()->comment('message_id e chave de deduplicação na publicação');
            $table->string('event_type', 100)->comment('TravelOrderApproved ou TravelOrderCancelled');
            $table->json('payload')->comment('Envelope do evento, no formato de contracts/events, publicado como corpo da mensagem');
            $table->dateTime('occurred_at')->comment('Em UTC');
            $table->dateTime('published_at')->nullable()->comment('Em UTC; nula enquanto o evento está pendente');
            $table->unsignedInteger('attempts')->default(0)->comment('Tentativas de publicação que falharam');

            $table->index(['published_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
    }
};
