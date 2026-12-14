package notification

import (
	"encoding/json/jsontext"
	json "encoding/json/v2"
	"errors"
	"fmt"
	"net/mail"
	"regexp"
	"strings"
	"time"
)

// ParseDecisionEvent interpreta e valida o corpo da mensagem. O erro diz o motivo da recusa:
// JSON inválido, tipo de evento desconhecido ou campos faltando ou fora do formato. Campos a mais
// são ignorados, para um campo novo no produtor não derrubar o consumidor.
func ParseDecisionEvent(body []byte) (DecisionEvent, error) {
	var wire wireEvent
	// O encoding/json/v2 compara os nomes dos campos respeitando maiúsculas, como o schema, e
	// recusa nomes repetidos e o que vier depois do primeiro valor JSON.
	if err := json.Unmarshal(body, &wire); err != nil {
		return DecisionEvent{}, fmt.Errorf("JSON inválido ou fora do formato do evento: %w", err)
	}
	var decision Decision
	if wire.EventType != nil {
		known := false
		if decision, known = decisionByEventType[*wire.EventType]; !known {
			return DecisionEvent{}, fmt.Errorf("tipo de evento desconhecido: %q", *wire.EventType)
		}
	}

	v := &validation{}
	event := v.event(wire, decision)
	if err := v.err(); err != nil {
		return DecisionEvent{}, err
	}
	return event, nil
}

// Formato do evento como chega na fila. Ponteiros distinguem campo ausente de valor vazio.
type (
	wireEvent struct {
		EventID       *string   `json:"event_id"`
		EventType     *string   `json:"event_type"`
		SchemaVersion *int      `json:"schema_version"`
		OccurredAt    *string   `json:"occurred_at"`
		Data          *wireData `json:"data"`
	}
	wireData struct {
		TravelOrder *wireTravelOrder `json:"travel_order"`
		Requester   *wireRequester   `json:"requester"`
		Decision    *wireDecision    `json:"decision"`
	}
	wireTravelOrder struct {
		ID          *string          `json:"id"`
		Destination *wireDestination `json:"destination"`
		DepartureAt *string          `json:"departure_at"`
		// jsontext.Value separa a Volta ausente (nil) da Volta nula ("null"), que o contrato permite.
		ReturnAt jsontext.Value `json:"return_at"`
		Status   *string        `json:"status"`
	}
	wireDestination struct {
		ID    *int    `json:"id"`
		Name  *string `json:"name"`
		State *string `json:"state"`
	}
	wireRequester struct {
		ID    *string `json:"id"`
		Name  *string `json:"name"`
		Email *string `json:"email"`
	}
	wireDecision struct {
		DecidedBy *wireAdministrator `json:"decided_by"`
		DecidedAt *string            `json:"decided_at"`
	}
	wireAdministrator struct {
		ID   *string `json:"id"`
		Name *string `json:"name"`
	}
)

var (
	uuidPattern  = regexp.MustCompile(`^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$`)
	utcPattern   = regexp.MustCompile(`^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$`)
	statePattern = regexp.MustCompile(`^[A-Z]{2}$`)
)

// validation junta todos os problemas do evento, para o log da recusa trazer o motivo completo.
type validation struct {
	problems []string
}

func (v *validation) err() error {
	if len(v.problems) == 0 {
		return nil
	}
	return errors.New("campos faltando ou fora do formato: " + strings.Join(v.problems, "; "))
}

func (v *validation) problem(field, issue string) {
	v.problems = append(v.problems, field+" "+issue)
}

func (v *validation) event(w wireEvent, decision Decision) DecisionEvent {
	event := DecisionEvent{
		EventID:   v.uuid("event_id", w.EventID),
		EventType: v.text("event_type", w.EventType),
		Decision:  decision,
	}
	switch {
	case w.SchemaVersion == nil:
		v.problem("schema_version", "ausente")
	case *w.SchemaVersion != 1:
		v.problem("schema_version", fmt.Sprintf("é %d; este serviço só entende a versão 1", *w.SchemaVersion))
	}
	v.utc("occurred_at", w.OccurredAt)

	if w.Data == nil {
		v.problem("data", "ausente")
		return event
	}
	event.TravelOrder = v.travelOrder(w.Data.TravelOrder, event.Decision)
	event.Recipient = v.recipient(w.Data.Requester)
	v.decision(w.Data.Decision)
	return event
}

func (v *validation) travelOrder(w *wireTravelOrder, decision Decision) TravelOrder {
	const field = "data.travel_order"
	if w == nil {
		v.problem(field, "ausente")
		return TravelOrder{}
	}
	order := TravelOrder{
		ID:          v.uuid(field+".id", w.ID),
		Destination: v.destination(w.Destination),
		DepartureAt: v.utc(field+".departure_at", w.DepartureAt),
		ReturnAt:    v.optionalUTC(field+".return_at", w.ReturnAt),
	}
	status := v.text(field+".status", w.Status)
	if status != "" && decision != "" && Decision(status) != decision {
		v.problem(field+".status", fmt.Sprintf("é %q, mas o evento é de pedido %q", status, decision))
	}
	return order
}

func (v *validation) destination(w *wireDestination) Destination {
	const field = "data.travel_order.destination"
	if w == nil {
		v.problem(field, "ausente")
		return Destination{}
	}
	destination := Destination{
		Name:  v.text(field+".name", w.Name),
		State: v.text(field+".state", w.State),
	}
	switch {
	case w.ID == nil:
		v.problem(field+".id", "ausente")
	case *w.ID < 1:
		v.problem(field+".id", "precisa ser um código IBGE positivo")
	default:
		destination.ID = *w.ID
	}
	if destination.State != "" && !statePattern.MatchString(destination.State) {
		v.problem(field+".state", "precisa ser a UF em duas letras maiúsculas")
	}
	return destination
}

func (v *validation) recipient(w *wireRequester) Recipient {
	const field = "data.requester"
	if w == nil {
		v.problem(field, "ausente")
		return Recipient{}
	}
	v.text(field+".id", w.ID)
	recipient := Recipient{
		Name:  v.text(field+".name", w.Name),
		Email: v.text(field+".email", w.Email),
	}
	if recipient.Email != "" {
		if address, err := mail.ParseAddress(recipient.Email); err != nil || address.Address != recipient.Email {
			v.problem(field+".email", "não é um e-mail válido")
		}
	}
	return recipient
}

func (v *validation) decision(w *wireDecision) {
	const field = "data.decision"
	if w == nil {
		v.problem(field, "ausente")
		return
	}
	if w.DecidedBy == nil {
		v.problem(field+".decided_by", "ausente")
	} else {
		v.text(field+".decided_by.id", w.DecidedBy.ID)
		v.text(field+".decided_by.name", w.DecidedBy.Name)
	}
	v.utc(field+".decided_at", w.DecidedAt)
}

// text exige um texto presente e não vazio.
func (v *validation) text(field string, value *string) string {
	if value == nil || *value == "" {
		v.problem(field, "ausente")
		return ""
	}
	return *value
}

func (v *validation) uuid(field string, value *string) string {
	id := v.text(field, value)
	if id != "" && !uuidPattern.MatchString(id) {
		v.problem(field, "não é um UUID")
	}
	return id
}

// utc exige data e hora em ISO 8601 e UTC, sem frações de segundo, como 2027-03-15T12:30:00Z.
func (v *validation) utc(field string, value *string) time.Time {
	text := v.text(field, value)
	if text == "" {
		return time.Time{}
	}
	instant, err := time.Parse(time.RFC3339, text)
	if err != nil || !utcPattern.MatchString(text) {
		v.problem(field, "precisa ser data e hora em UTC, como 2027-03-15T12:30:00Z")
	}
	return instant
}

func (v *validation) optionalUTC(field string, raw jsontext.Value) *time.Time {
	if raw == nil {
		v.problem(field, "ausente (no pedido só de ida, vem nula)")
		return nil
	}
	var value *string
	if err := json.Unmarshal(raw, &value); err != nil {
		v.problem(field, "precisa ser data e hora em UTC ou nula")
		return nil
	}
	if value == nil {
		return nil
	}
	instant := v.utc(field, value)
	return &instant
}
