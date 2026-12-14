package notification

import (
	"context"
	"fmt"
	"log/slog"
	"time"
)

// Delivery é uma mensagem recebida da fila, com o que o Handler precisa para tratá-la.
type Delivery interface {
	Body() []byte
	MessageID() string
	// Ack confirma a mensagem, que sai da fila.
	Ack() error
	// Reject recusa a mensagem sem reenfileirar; a fila a manda para a de mensagens mortas.
	Reject() error
}

// Handler trata cada mensagem de Decisão: registra a Notificação ao Destinatário (envio simulado,
// só no log) e confirma a mensagem. A mensagem que não segue o contrato é rejeitada sem
// reenfileirar. Não deduplica: a garantia de entrega única é do produtor e do RabbitMQ (ADR 0002).
type Handler struct {
	logger *slog.Logger
}

// NewHandler cria o Handler que registra as Notificações no logger.
func NewHandler(logger *slog.Logger) *Handler {
	return &Handler{logger: logger}
}

// Handle trata uma mensagem. A Notificação vai para o log antes do ack, para uma queda no meio do
// caminho reentregar a mensagem em vez de perder a Notificação. O erro devolvido é só o do ack ou
// da rejeição, que normalmente quer dizer que o canal com o RabbitMQ caiu.
func (h *Handler) Handle(ctx context.Context, delivery Delivery) error {
	event, err := ParseDecisionEvent(delivery.Body())
	if err != nil {
		h.logger.LogAttrs(ctx, slog.LevelWarn, "Mensagem rejeitada sem reenfileirar (vai para a fila de mensagens mortas)",
			slog.String("message_id", delivery.MessageID()),
			slog.String("reason", err.Error()),
		)
		if err := delivery.Reject(); err != nil {
			return fmt.Errorf("rejeitar a mensagem %q: %w", delivery.MessageID(), err)
		}
		return nil
	}

	h.logNotification(ctx, event)
	if err := delivery.Ack(); err != nil {
		return fmt.Errorf("confirmar a mensagem do evento %s: %w", event.EventID, err)
	}
	return nil
}

func (h *Handler) logNotification(ctx context.Context, event DecisionEvent) {
	order := event.TravelOrder
	h.logger.LogAttrs(ctx, slog.LevelInfo, "Notificação registrada (envio simulado)",
		slog.String("event_id", event.EventID),
		slog.String("event_type", event.EventType),
		slog.String("decision", string(event.Decision)),
		slog.String("travel_order_id", order.ID),
		slog.Group("destination",
			slog.Int("id", order.Destination.ID),
			slog.String("name", order.Destination.Name),
			slog.String("state", order.Destination.State),
		),
		slog.Time("departure_at", order.DepartureAt),
		slog.Any("return_at", order.ReturnAt),
		slog.Group("recipient",
			slog.String("name", event.Recipient.Name),
			slog.String("email", event.Recipient.Email),
		),
		slog.String("text", notificationText(event)),
	)
}

// notificationText é o texto que o Destinatário receberia.
func notificationText(event DecisionEvent) string {
	order := event.TravelOrder
	trip := "Ida em " + formatInstant(order.DepartureAt)
	if order.ReturnAt != nil {
		trip += ", Volta em " + formatInstant(*order.ReturnAt)
	} else {
		trip += ", só de ida"
	}
	return fmt.Sprintf("%s, seu Pedido de Viagem para %s - %s (%s) foi %s.",
		event.Recipient.Name, order.Destination.Name, order.Destination.State, trip, event.Decision.Label())
}

func formatInstant(t time.Time) string {
	return t.UTC().Format("02/01/2006 15:04") + " UTC"
}
