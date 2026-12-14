<?php

namespace Tests\Support;

use TravelOrders\Application\EventPublishing\DuplicateEventRejected;
use TravelOrders\Application\EventPublishing\EventMessage;
use TravelOrders\Application\EventPublishing\EventPublisher;
use TravelOrders\Application\EventPublishing\EventPublishingFailed;

/**
 * Faz o papel do RabbitMQ nos testes do relay: guarda as mensagens confirmadas, recusa uma
 * mensagem com a chave de deduplicação de outra já recebida, como a fila com deduplicação
 * enquanto ninguém consome as mensagens, e, quando mandado, deixa de confirmar, como um broker
 * fora do ar.
 */
final class FakeEventPublisher implements EventPublisher
{
    /** @var list<EventMessage> mensagens confirmadas, na ordem em que foram publicadas */
    public array $published = [];

    /** Quantas mensagens ainda confirma antes de cair; null não cai. */
    private ?int $confirmationsBeforeGoingDown = null;

    private bool $down = false;

    /** Quantas tentativas ainda recusa antes de voltar sozinho; null fica fora do ar até comeBack(). */
    private ?int $failedAttemptsBeforeComingBack = null;

    /** @var (callable(): void)|null o que acontece no resto do sistema enquanto uma mensagem é publicada */
    private $whilePublishing = null;

    public function publish(EventMessage $message): void
    {
        if ($this->whilePublishing !== null) {
            ($this->whilePublishing)();
        }

        foreach ($this->published as $alreadyInTheQueue) {
            if ($alreadyInTheQueue->deduplicationKey === $message->deduplicationKey) {
                throw new DuplicateEventRejected('Mensagem repetida (falso).');
            }
        }

        if ($this->confirmationsBeforeGoingDown === 0) {
            $this->confirmationsBeforeGoingDown = null;
            $this->down = true;
        }

        if ($this->down) {
            $this->failAttempt();
        }

        if ($this->confirmationsBeforeGoingDown !== null) {
            $this->confirmationsBeforeGoingDown--;
        }

        $this->published[] = $message;
    }

    /**
     * Executa $action durante cada publicação, como se acontecesse enquanto o relay espera o broker.
     *
     * @param  callable(): void  $action
     */
    public function whilePublishing(callable $action): void
    {
        $this->whilePublishing = $action;
    }

    /** O broker cai: nenhuma mensagem é mais confirmada até comeBack(). */
    public function goDown(): void
    {
        $this->down = true;
        $this->failedAttemptsBeforeComingBack = null;
    }

    /** O broker cai e volta sozinho depois de recusar $attempts tentativas de publicação. */
    public function goDownFor(int $attempts): void
    {
        $this->down = true;
        $this->failedAttemptsBeforeComingBack = $attempts;
    }

    /** O broker confirma mais $confirmations mensagens e então cai, até comeBack(). */
    public function failAfter(int $confirmations): void
    {
        $this->confirmationsBeforeGoingDown = $confirmations;
    }

    /** O broker volta a confirmar tudo. */
    public function comeBack(): void
    {
        $this->down = false;
        $this->failedAttemptsBeforeComingBack = null;
    }

    private function failAttempt(): void
    {
        if ($this->failedAttemptsBeforeComingBack !== null && --$this->failedAttemptsBeforeComingBack === 0) {
            $this->comeBack();
        }

        throw new EventPublishingFailed('RabbitMQ fora do ar (falso).');
    }
}
