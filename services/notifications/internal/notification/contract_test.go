package notification_test

import (
	"bytes"
	"encoding/json"
	"os"
	"path/filepath"
	"testing"

	"github.com/santhosh-tekuri/jsonschema/v6"
)

// Contrato do evento de Decisão (ADR 0002): o serviço aceita todo exemplo válido do JSON Schema
// versionado em contracts/events e rejeita eventos que quebram o contrato. Cada evento inválido
// daqui é conferido contra o próprio schema antes, para o teste não aceitar um falso inválido.
// A exceção deliberada são os campos a mais (additionalProperties), que o serviço ignora: ver
// TestUnknownExtraFieldsAreIgnored.

const decisionEventSchemaID = "https://github.com/IgorSiqueira/travel-orders-service/blob/main/contracts/events/travel-order-decision.v1.schema.json"

func TestEveryValidExampleOfTheSchemaBecomesANotification(t *testing.T) {
	contract := loadDecisionEventContract(t)
	if len(contract.examples) == 0 {
		t.Fatal("o schema deveria trazer exemplos válidos em examples")
	}

	for i, example := range contract.examples {
		body := mustMarshal(t, example)
		contract.assertValid(t, body)

		logs := &logRecorder{}
		delivery := &fakeDelivery{body: body, logs: logs}
		mustHandle(t, logs, delivery)

		if delivery.outcome != acked {
			t.Errorf("exemplo %d deveria ter sido confirmado (ack); ficou %q. Log: %s", i, delivery.outcome, logs.buf.String())
		}
	}
}

func TestEventsThatBreakTheSchemaAreRejected(t *testing.T) {
	contract := loadDecisionEventContract(t)

	cases := map[string]func(event map[string]any){
		"event_id ausente":                  func(e map[string]any) { delete(e, "event_id") },
		"event_id que não é UUID":           func(e map[string]any) { e["event_id"] = "evento-1" },
		"event_id com outra caixa no nome":  func(e map[string]any) { e["EVENT_ID"] = e["event_id"]; delete(e, "event_id") },
		"e-mail com outra caixa no nome":    func(e map[string]any) { requester(e)["Email"] = requester(e)["email"]; delete(requester(e), "email") },
		"event_type ausente":                func(e map[string]any) { delete(e, "event_type") },
		"event_type desconhecido":           func(e map[string]any) { e["event_type"] = "TravelOrderRejected" },
		"schema_version ausente":            func(e map[string]any) { delete(e, "schema_version") },
		"schema_version de outra versão":    func(e map[string]any) { e["schema_version"] = 2 },
		"occurred_at ausente":               func(e map[string]any) { delete(e, "occurred_at") },
		"occurred_at fora de UTC":           func(e map[string]any) { e["occurred_at"] = "2027-03-11T05:15:00-03:00" },
		"data ausente":                      func(e map[string]any) { delete(e, "data") },
		"pedido ausente":                    func(e map[string]any) { delete(obj(e, "data"), "travel_order") },
		"id do pedido ausente":              func(e map[string]any) { delete(order(e), "id") },
		"Destino ausente":                   func(e map[string]any) { delete(order(e), "destination") },
		"id do Destino como texto":          func(e map[string]any) { obj(order(e), "destination")["id"] = "3550308" },
		"id do Destino zerado":              func(e map[string]any) { obj(order(e), "destination")["id"] = 0 },
		"nome do Destino vazio":             func(e map[string]any) { obj(order(e), "destination")["name"] = "" },
		"UF do Destino ausente":             func(e map[string]any) { delete(obj(order(e), "destination"), "state") },
		"UF do Destino em minúsculas":       func(e map[string]any) { obj(order(e), "destination")["state"] = "sp" },
		"Ida ausente":                       func(e map[string]any) { delete(order(e), "departure_at") },
		"Ida sem ser data":                  func(e map[string]any) { order(e)["departure_at"] = "amanhã" },
		"Volta ausente (nem nula)":          func(e map[string]any) { delete(order(e), "return_at") },
		"Volta fora de UTC":                 func(e map[string]any) { order(e)["return_at"] = "2027-03-20T18:00:00-03:00" },
		"status ausente":                    func(e map[string]any) { delete(order(e), "status") },
		"status que não bate com a Decisão": func(e map[string]any) { order(e)["status"] = "cancelled" },
		"status ainda Solicitado":           func(e map[string]any) { order(e)["status"] = "requested" },
		"Solicitante ausente":               func(e map[string]any) { delete(obj(e, "data"), "requester") },
		"id do Solicitante ausente":         func(e map[string]any) { delete(requester(e), "id") },
		"nome do Destinatário ausente":      func(e map[string]any) { delete(requester(e), "name") },
		"e-mail do Destinatário ausente":    func(e map[string]any) { delete(requester(e), "email") },
		"e-mail do Destinatário inválido":   func(e map[string]any) { requester(e)["email"] = "bruno.costa" },
		"Decisão ausente":                   func(e map[string]any) { delete(obj(e, "data"), "decision") },
		"quem decidiu ausente":              func(e map[string]any) { delete(obj(obj(e, "data"), "decision"), "decided_by") },
		"nome de quem decidiu vazio":        func(e map[string]any) { obj(obj(obj(e, "data"), "decision"), "decided_by")["name"] = "" },
		"data da Decisão ausente":           func(e map[string]any) { delete(obj(obj(e, "data"), "decision"), "decided_at") },
	}

	for name, breakContract := range cases {
		t.Run(name, func(t *testing.T) {
			event := contract.approvedExample(t)
			breakContract(event)
			body := mustMarshal(t, event)
			contract.assertInvalid(t, body)

			logs := &logRecorder{}
			delivery := &fakeDelivery{body: body, logs: logs}
			mustHandle(t, logs, delivery)

			if delivery.outcome != rejected {
				t.Fatalf("o evento deveria ter sido rejeitado; ficou %q. Log: %s", delivery.outcome, logs.buf.String())
			}
			if line := logs.single(t); line["reason"] == "" || line["reason"] == nil {
				t.Errorf("a rejeição deveria registrar o motivo: %#v", line)
			}
		})
	}

	for name, body := range map[string]string{
		"JSON que não é objeto": `["TravelOrderApproved"]`,
		"JSON nulo":             `null`,
	} {
		t.Run(name, func(t *testing.T) {
			contract.assertInvalid(t, []byte(body))

			logs := &logRecorder{}
			delivery := &fakeDelivery{body: []byte(body), logs: logs}
			mustHandle(t, logs, delivery)

			if delivery.outcome != rejected {
				t.Fatalf("o evento deveria ter sido rejeitado; ficou %q", delivery.outcome)
			}
		})
	}
}

type decisionEventContract struct {
	schema   *jsonschema.Schema
	examples []any
}

// loadDecisionEventContract lê o schema da raiz do repositório; CONTRACTS_PATH troca o diretório.
func loadDecisionEventContract(t *testing.T) decisionEventContract {
	t.Helper()
	dir := os.Getenv("CONTRACTS_PATH")
	if dir == "" {
		dir = filepath.Join("..", "..", "..", "..", "contracts")
	}
	file, err := os.Open(filepath.Join(dir, "events", "travel-order-decision.v1.schema.json"))
	if err != nil {
		t.Fatalf("não achei o contrato do evento (defina CONTRACTS_PATH): %v", err)
	}
	defer file.Close()

	doc, err := jsonschema.UnmarshalJSON(file)
	if err != nil {
		t.Fatal(err)
	}
	compiler := jsonschema.NewCompiler()
	compiler.AssertFormat()
	if err := compiler.AddResource(decisionEventSchemaID, doc); err != nil {
		t.Fatal(err)
	}
	schema, err := compiler.Compile(decisionEventSchemaID)
	if err != nil {
		t.Fatal(err)
	}
	examples, _ := doc.(map[string]any)["examples"].([]any)

	return decisionEventContract{schema: schema, examples: examples}
}

// approvedExample devolve uma cópia do exemplo de TravelOrderApproved, para cada caso alterar à vontade.
func (c decisionEventContract) approvedExample(t *testing.T) map[string]any {
	t.Helper()
	for _, example := range c.examples {
		var event map[string]any
		if err := json.Unmarshal(mustMarshal(t, example), &event); err != nil {
			t.Fatal(err)
		}
		if event["event_type"] == "TravelOrderApproved" {
			return event
		}
	}
	t.Fatal("o schema deveria trazer um exemplo de TravelOrderApproved")
	return nil
}

func (c decisionEventContract) assertValid(t *testing.T, body []byte) {
	t.Helper()
	if err := c.validate(t, body); err != nil {
		t.Fatalf("o evento deveria seguir o schema: %v\n%s", err, body)
	}
}

func (c decisionEventContract) assertInvalid(t *testing.T, body []byte) {
	t.Helper()
	if c.validate(t, body) == nil {
		t.Fatalf("o próprio schema aceita este evento, então ele não serve de exemplo inválido:\n%s", body)
	}
}

func (c decisionEventContract) validate(t *testing.T, body []byte) error {
	t.Helper()
	instance, err := jsonschema.UnmarshalJSON(bytes.NewReader(body))
	if err != nil {
		t.Fatal(err)
	}
	return c.schema.Validate(instance)
}

func mustMarshal(t *testing.T, v any) []byte {
	t.Helper()
	body, err := json.Marshal(v)
	if err != nil {
		t.Fatal(err)
	}
	return body
}

func obj(parent map[string]any, key string) map[string]any {
	return parent[key].(map[string]any)
}

func order(event map[string]any) map[string]any {
	return obj(obj(event, "data"), "travel_order")
}

func requester(event map[string]any) map[string]any {
	return obj(obj(event, "data"), "requester")
}
