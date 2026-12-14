// Package rabbitmq consome a fila de Decisões do RabbitMQ e reconecta sozinho quando a conexão cai.
package rabbitmq

import (
	"context"
	"errors"
	"fmt"
	"log/slog"
	"net/url"
	"sync/atomic"
	"time"

	amqp "github.com/rabbitmq/amqp091-go"

	"github.com/IgorSiqueira/travel-orders-service/services/notifications/internal/notification"
)

// MessageHandler trata cada mensagem recebida, confirmando ou rejeitando.
type MessageHandler interface {
	Handle(ctx context.Context, delivery notification.Delivery) error
}

// Consumer consome a fila com prefetch limitado, entrega cada mensagem ao Handler, uma de cada
// vez, e reconecta com espera crescente quando a conexão ou o canal caem. Não declara filas nem
// exchanges: a topologia vem do arquivo de definições do RabbitMQ.
type Consumer struct {
	URL      string
	Queue    string
	Prefetch int
	Handler  MessageHandler
	Logger   *slog.Logger
	Backoff  Backoff

	consuming atomic.Bool
}

// Connected diz se há conexão ativa com o RabbitMQ consumindo a fila.
func (c *Consumer) Connected() bool {
	return c.consuming.Load()
}

// Run consome até o contexto ser cancelado.
func (c *Consumer) Run(ctx context.Context) {
	attempt := 0
	for {
		consumed, err := c.consume(ctx)
		if ctx.Err() != nil {
			return
		}
		if consumed {
			attempt = 0
		}
		delay := c.Backoff.Delay(attempt)
		attempt++
		c.Logger.LogAttrs(ctx, slog.LevelWarn, "Não foi possível consumir a fila de Decisões; tentando de novo com espera crescente",
			slog.String("error", err.Error()),
			slog.Int("attempt", attempt),
			slog.String("retry_in", delay.String()),
		)

		timer := time.NewTimer(delay)
		select {
		case <-ctx.Done():
			timer.Stop()
			return
		case <-timer.C:
		}
	}
}

// consume conecta, consome até a conexão cair ou o contexto ser cancelado e diz se chegou a
// consumir, para a espera da reconexão recomeçar do início depois de uma conexão que funcionou.
func (c *Consumer) consume(ctx context.Context) (consumed bool, err error) {
	conn, err := amqp.DialConfig(c.URL, amqp.Config{
		Heartbeat:  10 * time.Second,
		Locale:     "en_US",
		Properties: amqp.Table{"connection_name": "notifications"},
	})
	if err != nil {
		return false, fmt.Errorf("conectar em %s: %w", redact(c.URL), err)
	}
	defer conn.Close()
	connClosed := conn.NotifyClose(make(chan *amqp.Error, 1))

	channel, err := conn.Channel()
	if err != nil {
		return false, fmt.Errorf("abrir canal: %w", err)
	}
	channelClosed := channel.NotifyClose(make(chan *amqp.Error, 1))

	if err := channel.Qos(c.Prefetch, 0, false); err != nil {
		return false, fmt.Errorf("definir o prefetch: %w", err)
	}
	deliveries, err := channel.Consume(c.Queue, "", false, false, false, false, nil)
	if err != nil {
		var amqpErr *amqp.Error
		if errors.As(err, &amqpErr) && amqpErr.Code == amqp.NotFound {
			return false, fmt.Errorf("a fila %q não existe; ela é declarada pelas definições do RabbitMQ, não por este serviço: %w", c.Queue, err)
		}
		return false, fmt.Errorf("consumir a fila %q: %w", c.Queue, err)
	}

	c.consuming.Store(true)
	defer c.consuming.Store(false)
	c.Logger.LogAttrs(ctx, slog.LevelInfo, "Conectado ao RabbitMQ; consumindo a fila de Decisões",
		slog.String("rabbitmq", redact(c.URL)),
		slog.String("queue", c.Queue),
		slog.Int("prefetch", c.Prefetch),
	)

	for {
		select {
		case <-ctx.Done():
			// As mensagens entregues e ainda não confirmadas voltam para a fila quando a conexão fecha.
			return true, nil
		case d, open := <-deliveries:
			if !open {
				return true, closeReason(connClosed, channelClosed)
			}
			if err := c.Handler.Handle(ctx, delivery{d}); err != nil {
				c.Logger.LogAttrs(ctx, slog.LevelError, "Falha ao confirmar ou rejeitar a mensagem; ela volta para a fila quando a conexão fechar",
					slog.String("error", err.Error()),
				)
			}
		}
	}
}

// closeReason diz por que a entrega parou, se o RabbitMQ informou.
func closeReason(connClosed, channelClosed <-chan *amqp.Error) error {
	select {
	case err := <-connClosed:
		if err != nil {
			return fmt.Errorf("a conexão com o RabbitMQ caiu: %w", err)
		}
	case err := <-channelClosed:
		if err != nil {
			return fmt.Errorf("o canal com o RabbitMQ fechou: %w", err)
		}
	default:
	}
	return errors.New("o RabbitMQ parou de entregar mensagens (conexão, canal ou consumidor encerrado)")
}

// redact tira a senha da URL para ela poder ir para o log.
func redact(raw string) string {
	u, err := url.Parse(raw)
	if err != nil {
		return "(URL inválida)"
	}
	return u.Redacted()
}

// delivery adapta a mensagem do amqp091-go ao que o Handler usa.
type delivery struct {
	d amqp.Delivery
}

func (x delivery) Body() []byte      { return x.d.Body }
func (x delivery) MessageID() string { return x.d.MessageId }
func (x delivery) Ack() error        { return x.d.Ack(false) }
func (x delivery) Reject() error     { return x.d.Reject(false) }
