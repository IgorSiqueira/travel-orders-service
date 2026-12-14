// Package config lê a configuração do serviço das variáveis de ambiente.
package config

import (
	"errors"
	"fmt"
	"log/slog"
	"net/url"
	"strconv"

	amqp "github.com/rabbitmq/amqp091-go"
)

// Config é a configuração do serviço de Notificações.
type Config struct {
	// RabbitMQURL é a URL AMQP do RabbitMQ (RABBITMQ_URL, sem credenciais) com o usuário e a
	// senha de RABBITMQ_USER e RABBITMQ_PASSWORD já codificados nela.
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
		Queue:    get("NOTIFICATIONS_QUEUE", "notifications.travel-order-decisions"),
		HTTPPort: get("HTTP_PORT", "8080"),
	}
	var problems []error

	rabbitMQURL, err := withCredentials(
		get("RABBITMQ_URL", "amqp://rabbitmq:5672/"),
		get("RABBITMQ_USER", "travel"),
		get("RABBITMQ_PASSWORD", "travel"),
	)
	if err != nil {
		problems = append(problems, err)
	}
	cfg.RabbitMQURL = rabbitMQURL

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

// withCredentials põe usuário e senha na URL, codificados. Eles ficam fora de RABBITMQ_URL porque
// o compose não codifica caracteres especiais, e uma senha com @, /, # ou % quebraria a URL.
// Os erros não repetem a URL nem o erro do parser, que poderiam mostrar a senha.
func withCredentials(raw, user, password string) (string, error) {
	u, err := url.Parse(raw)
	if err != nil || (u.Scheme != "amqp" && u.Scheme != "amqps") || u.Host == "" {
		return "", errors.New("RABBITMQ_URL precisa ser uma URL amqp:// ou amqps:// sem credenciais, como amqp://rabbitmq:5672/")
	}
	if u.User != nil {
		return "", errors.New("RABBITMQ_URL não pode trazer usuário e senha; use RABBITMQ_USER e RABBITMQ_PASSWORD")
	}
	u.User = url.UserPassword(user, password)
	if _, err := amqp.ParseURI(u.String()); err != nil {
		return "", errors.New("RABBITMQ_URL, RABBITMQ_USER ou RABBITMQ_PASSWORD não formam uma URL AMQP válida")
	}
	return u.String(), nil
}
