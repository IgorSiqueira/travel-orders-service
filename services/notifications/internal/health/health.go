// Package health expõe o GET /health do serviço de Notificações.
package health

import (
	"encoding/json"
	"net/http"
)

type status struct {
	Status   string `json:"status"`
	RabbitMQ string `json:"rabbitmq"`
}

// Handler responde GET /health com 200 enquanto connected diz que a conexão com o RabbitMQ está
// ativa e consumindo a fila, e com 503 caso contrário.
func Handler(connected func() bool) http.Handler {
	mux := http.NewServeMux()
	mux.HandleFunc("GET /health", func(w http.ResponseWriter, _ *http.Request) {
		code, body := http.StatusOK, status{Status: "ok", RabbitMQ: "connected"}
		if !connected() {
			code, body = http.StatusServiceUnavailable, status{Status: "unavailable", RabbitMQ: "disconnected"}
		}
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(code)
		_ = json.NewEncoder(w).Encode(body)
	})
	return mux
}
