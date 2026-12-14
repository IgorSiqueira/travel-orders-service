// Package config lê a configuração do serviço das variáveis de ambiente.
package config

import (
	"errors"
	"fmt"
	"log/slog"
	"strconv"

	amqp "github.com/rabbitmq/amqp091-go"
)

// Config é a configuração do serviço de Notificações.
type Config struct {
	// RabbitMQURL é a URL AMQP do RabbitMQ, com usuário e senha (RABBITMQ_URL).
	RabbitMQURL string
	// Queue é a fila de Decisões consumida (NOTIFICATIONS_QUEUE). A topologia é declarada pelas
	// definições do RabbitMQ, não por este serviço.
	Queue string
	// Prefetch limita quantas mensagens o RabbitMQ entrega sem confirmação (NOTIFICATIONS_PREFETCH).
	Prefetch int
	// HTTPPort é a porta do GET /health dentro do container (HTTP_PORT).
	HTTPPort string
	// LogLevel é o nível mínimo do log (LOG_LEVEL: debug, info, warn ou error).
	LogLevel slog.Level
}

// Load lê a configuração, com padrões que servem ao compose de desenvolvimento; lookup é
// os.LookupEnv fora dos testes. Variável vazia vale como não definida.
func Load(lookup func(string) (string, bool)) (Config, error) {
	get := func(key, fallback string) string {
		if value, ok := lookup(key); ok && value != "" {
			return value
		}
		return fallback
	}

	cfg := Config{
		RabbitMQURL: get("RABBITMQ_URL", "amqp://travel:travel@rabbitmq:5672/"),
		Queue:       get("NOTIFICATIONS_QUEUE", "notifications.travel-order-decisions"),
		HTTPPort:    get("HTTP_PORT", "8080"),
	}
	var problems []error

	// O erro do parser repete a URL, com a senha; por isso a mensagem é própria.
	if _, err := amqp.ParseURI(cfg.RabbitMQURL); err != nil {
		problems = append(problems, errors.New("RABBITMQ_URL precisa ser uma URL amqp:// ou amqps://, como amqp://usuario:senha@rabbitmq:5672/"))
	}

	prefetch, err := strconv.Atoi(get("NOTIFICATIONS_PREFETCH", "10"))
	if err != nil || prefetch < 1 {
		problems = append(problems, errors.New("NOTIFICATIONS_PREFETCH precisa ser um número inteiro maior que zero"))
	}
	cfg.Prefetch = prefetch

	if port, err := strconv.Atoi(cfg.HTTPPort); err != nil || port < 1 || port > 65535 {
		problems = append(problems, fmt.Errorf("HTTP_PORT precisa ser uma porta entre 1 e 65535; veio %q", cfg.HTTPPort))
	}

	if err := cfg.LogLevel.UnmarshalText([]byte(get("LOG_LEVEL", "info"))); err != nil {
		problems = append(problems, errors.New("LOG_LEVEL precisa ser debug, info, warn ou error"))
	}

	if len(problems) > 0 {
		return Config{}, errors.Join(problems...)
	}
	return cfg, nil
}
