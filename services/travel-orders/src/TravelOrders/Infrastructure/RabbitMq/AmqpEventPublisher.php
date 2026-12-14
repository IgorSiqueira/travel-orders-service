<?php

namespace TravelOrders\Infrastructure\RabbitMq;

use InvalidArgumentException;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Connection\AMQPConnectionConfig;
use PhpAmqpLib\Connection\AMQPConnectionFactory;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use Throwable;
use TravelOrders\Application\EventPublishing\DuplicateEventRejected;
use TravelOrders\Application\EventPublishing\EventMessage;
use TravelOrders\Application\EventPublishing\EventPublisher;
use TravelOrders\Application\EventPublishing\EventPublishingFailed;

/**
 * Publica as mensagens de evento numa exchange do RabbitMQ com publisher confirms (ADR 0002).
 *
 * Cada mensagem sai persistente, com o event_id como message_id e no header que o plugin
 * rabbitmq-message-deduplication usa como chave de deduplicação na fila. A publicação é
 * mandatory: mensagem que não chega a nenhuma fila volta e conta como falha, para o evento
 * não ser marcado como publicado se a topologia não estiver lá.
 *
 * No RabbitMQ 4.3, a fila com deduplicação recusa a mensagem repetida com um nack (e a manda
 * para a dead-letter com x-death reason "maxlen"). As filas da topologia não têm limite de
 * tamanho, e o RabbitMQ só manda nack nesses casos ou num erro interno da fila, então o nack
 * é lido como repetição.
 *
 * Conecta só na primeira publicação e, depois de qualquer falha, descarta a conexão para
 * a próxima tentativa abrir outra (o RabbitMQ pode ter caído e voltado).
 */
final class AmqpEventPublisher implements EventPublisher
{
    /** Header que o plugin de deduplicação lê para saber se a mensagem é repetida. */
    public const DEDUPLICATION_HEADER = 'x-deduplication-header';

    private ?AbstractConnection $connection = null;

    private ?AMQPChannel $channel = null;

    /** O que o broker respondeu à última mensagem: confirmada, recusada ou devolvida por não ter fila. */
    private ?string $outcome = null;

    public function __construct(
        private readonly AMQPConnectionConfig $config,
        private readonly string $exchange,
        private readonly float $confirmTimeoutSeconds,
    ) {}

    /**
     * @param  string  $url  amqp://host:porta/vhost; usuário e senha vêm à parte
     */
    public static function fromUrl(string $url, string $user, string $password, string $exchange, float $confirmTimeoutSeconds): self
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? null) !== 'amqp' || ! isset($parts['host']) || isset($parts['user'])) {
            throw new InvalidArgumentException('RABBITMQ_URL precisa estar no formato amqp://host:porta/vhost, sem usuário e senha (que vão em RABBITMQ_USER e RABBITMQ_PASSWORD).');
        }

        $config = new AMQPConnectionConfig;
        $config->setHost($parts['host']);
        $config->setPort($parts['port'] ?? 5672);
        $config->setUser($user);
        $config->setPassword($password);
        $path = $parts['path'] ?? '';
        $config->setVhost($path === '' || $path === '/' ? '/' : rawurldecode(substr($path, 1)));
        $config->setConnectionName('travel-orders-relay');
        $config->setConnectionTimeout(3.0);
        $config->setReadTimeout(10.0);
        $config->setWriteTimeout(10.0);

        return new self($config, $exchange, $confirmTimeoutSeconds);
    }

    public function publish(EventMessage $message): void
    {
        try {
            $channel = $this->channel();
            $this->outcome = null;

            $channel->basic_publish(
                new AMQPMessage($message->body, [
                    'content_type' => 'application/json',
                    'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                    'message_id' => $message->messageId,
                    'type' => $message->type,
                    'application_headers' => new AMQPTable([self::DEDUPLICATION_HEADER => $message->deduplicationKey]),
                ]),
                $this->exchange,
                $message->routingKey,
                mandatory: true,
            );
            $channel->wait_for_pending_acks_returns($this->confirmTimeoutSeconds);
        } catch (Throwable $exception) {
            $this->disconnect();

            throw new EventPublishingFailed(
                sprintf('O RabbitMQ não confirmou o evento %s: %s', $message->messageId, $exception->getMessage()),
                previous: $exception,
            );
        }

        match ($this->outcome()) {
            'ack' => null,
            'nack' => throw new DuplicateEventRejected(sprintf('O RabbitMQ recusou o evento %s (nack): já há na fila uma mensagem com o mesmo event_id.', $message->messageId)),
            'returned' => throw new EventPublishingFailed(sprintf('O evento %s não chegou a nenhuma fila (routing key %s na exchange %s).', $message->messageId, $message->routingKey, $this->exchange)),
            default => throw new EventPublishingFailed(sprintf('O RabbitMQ não respondeu sobre o evento %s.', $message->messageId)),
        };
    }

    /**
     * Lido por um método porque é preenchido pelos handlers do canal, durante a espera pela confirmação.
     */
    private function outcome(): ?string
    {
        return $this->outcome;
    }

    private function channel(): AMQPChannel
    {
        if ($this->channel !== null && $this->channel->is_open()) {
            return $this->channel;
        }

        $this->disconnect();
        $this->connection = AMQPConnectionFactory::create($this->config);
        $channel = $this->connection->channel();
        // Uma mensagem devolvida (basic.return) chega antes da confirmação dela (basic.ack).
        $channel->set_return_listener(function (): void {
            $this->outcome = 'returned';
        });
        $channel->set_ack_handler(function (): void {
            $this->outcome ??= 'ack';
        });
        $channel->set_nack_handler(function (): void {
            $this->outcome = 'nack';
        });
        $channel->confirm_select();

        return $this->channel = $channel;
    }

    private function disconnect(): void
    {
        try {
            $this->connection?->close();
        } catch (Throwable) {
            // A conexão já estava quebrada: não há o que fechar.
        }

        $this->connection = null;
        $this->channel = null;
    }

    public function __destruct()
    {
        $this->disconnect();
    }
}
