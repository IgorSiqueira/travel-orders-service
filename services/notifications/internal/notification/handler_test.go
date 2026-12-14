package notification_test

import (
	"bytes"
	"encoding/json"
	"errors"
	"log/slog"
	"strings"
	"testing"

	"github.com/IgorSiqueira/travel-orders-service/services/notifications/internal/notification"
)

const approvedEvent = `{
  "event_id": "0b6f3a52-6c1e-4d0a-9a43-6f1d2c3b4a5e",
  "event_type": "TravelOrderApproved",
  "schema_version": 1,
  "occurred_at": "2027-03-11T08:15:00Z",
  "data": {
    "travel_order": {
      "id": "5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f",
      "destination": { "id": 3550308, "name": "São Paulo", "state": "SP" },
      "departure_at": "2027-03-15T12:30:00Z",
      "return_at": "2027-03-20T21:00:00Z",
      "status": "approved"
    },
    "requester": { "id": "a1b2c3d4-0000-4000-8000-000000000001", "name": "Bruno Costa", "email": "bruno.costa@example.com" },
    "decision": {
      "decided_by": { "id": "a1b2c3d4-0000-4000-8000-0000000000ad", "name": "Ana Lima" },
      "decided_at": "2027-03-11T08:15:00Z"
    }
  }
}`

func TestValidEventIsLoggedAsSimulatedNotificationAndThenAcked(t *testing.T) {
	logs := &logRecorder{}
	delivery := &fakeDelivery{body: []byte(approvedEvent), logs: logs}

	mustHandle(t, logs, delivery)

	if delivery.outcome != acked {
		t.Fatalf("a mensagem deveria ter sido confirmada (ack); ficou %q", delivery.outcome)
	}
	if delivery.linesBeforeOutcome != 1 {
		t.Fatalf("a Notificação deveria estar no log antes do ack; havia %d linha(s)", delivery.linesBeforeOutcome)
	}

	line := logs.single(t)
	want := map[string]any{
		"level":           "INFO",
		"msg":             "Notificação registrada (envio simulado)",
		"event_id":        "0b6f3a52-6c1e-4d0a-9a43-6f1d2c3b4a5e",
		"event_type":      "TravelOrderApproved",
		"decision":        "approved",
		"travel_order_id": "5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f",
		"departure_at":    "2027-03-15T12:30:00Z",
		"return_at":       "2027-03-20T21:00:00Z",
		"text":            "Bruno Costa, seu Pedido de Viagem para São Paulo - SP (Ida em 15/03/2027 12:30 UTC, Volta em 20/03/2027 21:00 UTC) foi Aprovado.",
	}
	for key, value := range want {
		if line[key] != value {
			t.Errorf("%s = %#v; esperado %#v", key, line[key], value)
		}
	}
	assertObject(t, line, "destination", map[string]any{"id": float64(3550308), "name": "São Paulo", "state": "SP"})
	assertObject(t, line, "recipient", map[string]any{"name": "Bruno Costa", "email": "bruno.costa@example.com"})
}

func TestCancelledOneWayOrderIsLoggedWithoutReturn(t *testing.T) {
	logs := &logRecorder{}
	delivery := &fakeDelivery{body: []byte(cancelledOneWayEvent), logs: logs}

	mustHandle(t, logs, delivery)

	if delivery.outcome != acked {
		t.Fatalf("a mensagem deveria ter sido confirmada (ack); ficou %q", delivery.outcome)
	}
	line := logs.single(t)
	if line["event_type"] != "TravelOrderCancelled" || line["decision"] != "cancelled" {
		t.Errorf("tipo da Decisão errado: event_type=%#v decision=%#v", line["event_type"], line["decision"])
	}
	if value, present := line["return_at"]; !present || value != nil {
		t.Errorf("return_at deveria ser null no pedido só de ida; veio %#v (presente: %v)", value, present)
	}
	assertObject(t, line, "recipient", map[string]any{"name": "Carla Dias", "email": "carla.dias@example.com"})
	if want := "Carla Dias, seu Pedido de Viagem para Rio de Janeiro - RJ (Ida em 02/04/2027 11:00 UTC, só de ida) foi Cancelado."; line["text"] != want {
		t.Errorf("text = %#v; esperado %#v", line["text"], want)
	}
}

func TestEventOfUnknownTypeIsRejectedWithTheReasonLogged(t *testing.T) {
	logs := &logRecorder{}
	body := strings.Replace(approvedEvent, `"TravelOrderApproved"`, `"TravelOrderArchived"`, 1)
	delivery := &fakeDelivery{body: []byte(body), logs: logs}

	mustHandle(t, logs, delivery)

	if delivery.outcome != rejected {
		t.Fatalf("a mensagem deveria ter sido rejeitada; ficou %q", delivery.outcome)
	}
	if reason := logs.single(t)["reason"]; reason != `tipo de evento desconhecido: "TravelOrderArchived"` {
		t.Errorf("motivo inesperado: %#v", reason)
	}
}

func TestEventWithMissingFieldsIsRejectedListingThem(t *testing.T) {
	logs := &logRecorder{}
	body := `{"event_id": "0b6f3a52-6c1e-4d0a-9a43-6f1d2c3b4a5e", "event_type": "TravelOrderApproved", "schema_version": 1,
	  "occurred_at": "2027-03-11T08:15:00Z", "data": {"travel_order": {"id": "5f0c6b1e-8d2a-4c3b-9e7f-1a2b3c4d5e6f",
	  "destination": {"id": 3550308, "name": "São Paulo", "state": "SP"}, "departure_at": "2027-03-15T12:30:00Z",
	  "return_at": null, "status": "approved"}, "requester": {"id": "a1", "name": "Bruno Costa"},
	  "decision": {"decided_by": {"id": "ad", "name": "Ana Lima"}}}}`
	delivery := &fakeDelivery{body: []byte(body), logs: logs}

	mustHandle(t, logs, delivery)

	if delivery.outcome != rejected {
		t.Fatalf("a mensagem deveria ter sido rejeitada; ficou %q", delivery.outcome)
	}
	want := "campos faltando ou fora do formato: data.requester.email ausente; data.decision.decided_at ausente"
	if reason := logs.single(t)["reason"]; reason != want {
		t.Errorf("motivo = %#v; esperado %#v", reason, want)
	}
}

func TestMalformedJSONAroundAValidEventIsRejected(t *testing.T) {
	for name, body := range map[string]string{
		"lixo depois do JSON":  approvedEvent + " lixo",
		"dois eventos colados": approvedEvent + approvedEvent,
		"campo repetido":       strings.Replace(approvedEvent, `"schema_version": 1,`, `"schema_version": 1, "schema_version": 1,`, 1),
		"UTF-8 inválido":       strings.Replace(approvedEvent, "Bruno Costa", "Bruno \xffCosta", 1),
	} {
		t.Run(name, func(t *testing.T) {
			logs := &logRecorder{}
			delivery := &fakeDelivery{body: []byte(body), logs: logs}

			mustHandle(t, logs, delivery)

			if delivery.outcome != rejected {
				t.Fatalf("a mensagem deveria ter sido rejeitada; ficou %q", delivery.outcome)
			}
			if reason, _ := logs.single(t)["reason"].(string); !strings.Contains(reason, "JSON inválido") {
				t.Errorf("o motivo deveria dizer que o JSON é inválido; veio %#v", reason)
			}
		})
	}
}

// Leitor tolerante: o schema fecha os objetos (additionalProperties false), mas um campo novo no
// produtor não pode mandar Decisões válidas para a fila de mensagens mortas. Decisão registrada no PR.
func TestUnknownExtraFieldsAreIgnored(t *testing.T) {
	logs := &logRecorder{}
	body := strings.Replace(approvedEvent, `"schema_version": 1,`, `"schema_version": 1, "trace_id": "abc",`, 1)
	delivery := &fakeDelivery{body: []byte(body), logs: logs}

	mustHandle(t, logs, delivery)

	if delivery.outcome != acked {
		t.Fatalf("a mensagem deveria ter sido confirmada (ack); ficou %q", delivery.outcome)
	}
}

func TestFailureToAckIsReturned(t *testing.T) {
	logs := &logRecorder{}
	delivery := &fakeDelivery{body: []byte(approvedEvent), logs: logs, settleErr: errors.New("canal fechado")}

	err := notification.NewHandler(logs.logger()).Handle(t.Context(), delivery)

	if err == nil || !strings.Contains(err.Error(), "canal fechado") {
		t.Fatalf("o erro do ack deveria voltar para quem consome a fila; veio %v", err)
	}
}

func TestFailureToRejectIsReturned(t *testing.T) {
	logs := &logRecorder{}
	delivery := &fakeDelivery{body: []byte(`não é JSON`), logs: logs, settleErr: errors.New("canal fechado")}

	err := notification.NewHandler(logs.logger()).Handle(t.Context(), delivery)

	if err == nil || !strings.Contains(err.Error(), "canal fechado") {
		t.Fatalf("o erro da rejeição deveria voltar para quem consome a fila; veio %v", err)
	}
}

func TestInvalidJSONIsRejectedToTheDeadLetterQueueWithTheReasonLogged(t *testing.T) {
	logs := &logRecorder{}
	delivery := &fakeDelivery{body: []byte(`{"event_id": "0b6f`), messageID: "msg-1", logs: logs}

	mustHandle(t, logs, delivery)

	if delivery.outcome != rejected {
		t.Fatalf("a mensagem deveria ter sido rejeitada; ficou %q", delivery.outcome)
	}
	line := logs.single(t)
	if line["level"] != "WARN" || line["msg"] != "Mensagem rejeitada sem reenfileirar (vai para a fila de mensagens mortas)" {
		t.Errorf("linha de rejeição inesperada: %#v", line)
	}
	if line["message_id"] != "msg-1" {
		t.Errorf("message_id = %#v; esperado msg-1", line["message_id"])
	}
	if reason, _ := line["reason"].(string); !strings.Contains(reason, "JSON inválido") {
		t.Errorf("o motivo deveria dizer que o JSON é inválido; veio %#v", line["reason"])
	}
}

const cancelledOneWayEvent = `{
  "event_id": "7d2e9c41-3b8f-4e6a-8c15-2a9b0d4e6f71",
  "event_type": "TravelOrderCancelled",
  "schema_version": 1,
  "occurred_at": "2027-03-11T09:00:00Z",
  "data": {
    "travel_order": {
      "id": "9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d",
      "destination": { "id": 3304557, "name": "Rio de Janeiro", "state": "RJ" },
      "departure_at": "2027-04-02T11:00:00Z",
      "return_at": null,
      "status": "cancelled"
    },
    "requester": { "id": "a1b2c3d4-0000-4000-8000-000000000002", "name": "Carla Dias", "email": "carla.dias@example.com" },
    "decision": {
      "decided_by": { "id": "a1b2c3d4-0000-4000-8000-0000000000ad", "name": "Ana Lima" },
      "decided_at": "2027-03-11T09:00:00Z"
    }
  }
}`

// --- dublês e utilitários ---

// mustHandle entrega a mensagem ao Handler; os dublês nunca falham no ack, então erro é defeito.
func mustHandle(t *testing.T, logs *logRecorder, delivery *fakeDelivery) {
	t.Helper()
	if err := notification.NewHandler(logs.logger()).Handle(t.Context(), delivery); err != nil {
		t.Fatalf("Handle devolveu erro: %v", err)
	}
}

type outcome string

const (
	pending  outcome = "pendente"
	acked    outcome = "ack"
	rejected outcome = "rejeitada"
)

// fakeDelivery faz o papel da mensagem do RabbitMQ e anota quantas linhas de log existiam
// no momento do ack ou da rejeição, para o teste conferir a ordem.
type fakeDelivery struct {
	body               []byte
	messageID          string
	logs               *logRecorder
	outcome            outcome
	linesBeforeOutcome int
	settleErr          error
}

func (d *fakeDelivery) Body() []byte      { return d.body }
func (d *fakeDelivery) MessageID() string { return d.messageID }

func (d *fakeDelivery) Ack() error {
	d.settle(acked)
	return d.settleErr
}

func (d *fakeDelivery) Reject() error {
	d.settle(rejected)
	return d.settleErr
}

func (d *fakeDelivery) settle(o outcome) {
	if d.outcome != "" && d.outcome != pending {
		panic("mensagem confirmada ou rejeitada duas vezes")
	}
	d.outcome = o
	d.linesBeforeOutcome = len(d.logs.lines())
}

// logRecorder captura o log JSON do slog para o teste ler linha a linha.
type logRecorder struct {
	buf bytes.Buffer
}

func (r *logRecorder) logger() *slog.Logger {
	return slog.New(slog.NewJSONHandler(&r.buf, &slog.HandlerOptions{Level: slog.LevelDebug}))
}

func (r *logRecorder) lines() []map[string]any {
	var lines []map[string]any
	for raw := range bytes.Lines(r.buf.Bytes()) {
		var line map[string]any
		if err := json.Unmarshal(raw, &line); err != nil {
			panic(err)
		}
		lines = append(lines, line)
	}
	return lines
}

func (r *logRecorder) single(t *testing.T) map[string]any {
	t.Helper()
	lines := r.lines()
	if len(lines) != 1 {
		t.Fatalf("esperava 1 linha de log, veio %d: %s", len(lines), r.buf.String())
	}
	return lines[0]
}

func assertObject(t *testing.T, line map[string]any, key string, want map[string]any) {
	t.Helper()
	got, ok := line[key].(map[string]any)
	if !ok {
		t.Fatalf("%s deveria ser um objeto; veio %#v", key, line[key])
	}
	for k, v := range want {
		if got[k] != v {
			t.Errorf("%s.%s = %#v; esperado %#v", key, k, got[k], v)
		}
	}
}
