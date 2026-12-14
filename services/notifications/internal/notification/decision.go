package notification

import "time"

// DecisionEvent é o evento TravelOrderApproved ou TravelOrderCancelled que Pedidos de Viagem
// publica, já validado contra o contrato (contracts/events/travel-order-decision.v1.schema.json).
// Traz só o que a Notificação usa.
type DecisionEvent struct {
	EventID     string
	EventType   string
	Decision    Decision
	TravelOrder TravelOrder
	Recipient   Recipient
}

// TravelOrder é o Pedido de Viagem como ficou depois da Decisão.
type TravelOrder struct {
	ID          string
	Destination Destination
	DepartureAt time.Time
	ReturnAt    *time.Time // nula no pedido só de ida
}

// Destination é a cidade do Catálogo de Destinos.
type Destination struct {
	ID    int
	Name  string
	State string
}

// Recipient é o Destinatário da Notificação: o Solicitante do pedido decidido.
type Recipient struct {
	Name  string
	Email string
}

// Decision é a Decisão sobre o pedido, com o valor do status que o pedido tem depois dela.
type Decision string

const (
	Approved  Decision = "approved"
	Cancelled Decision = "cancelled"
)

// Label é a Decisão como o Destinatário a lê.
func (d Decision) Label() string {
	switch d {
	case Approved:
		return "Aprovado"
	case Cancelled:
		return "Cancelado"
	default:
		return string(d)
	}
}

// decisionByEventType liga cada tipo de evento conhecido à Decisão que ele registra.
var decisionByEventType = map[string]Decision{
	"TravelOrderApproved":  Approved,
	"TravelOrderCancelled": Cancelled,
}
