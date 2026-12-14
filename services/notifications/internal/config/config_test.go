package config_test

import (
	"log/slog"
	"strings"
	"testing"

	"github.com/IgorSiqueira/travel-orders-service/services/notifications/internal/config"
)

func env(values map[string]string) func(string) (string, bool) {
	return func(key string) (string, bool) {
		value, ok := values[key]
		return value, ok
	}
}

func TestDefaultsPointToTheDevelopmentCompose(t *testing.T) {
	cfg, err := config.Load(env(nil))
	if err != nil {
		t.Fatal(err)
	}

	want := config.Config{
		RabbitMQURL: "amqp://travel:travel@rabbitmq:5672/",
		Queue:       "notifications.travel-order-decisions",
		Prefetch:    10,
		HTTPPort:    "8080",
		LogLevel:    slog.LevelInfo,
	}
	if cfg != want {
		t.Errorf("config = %+v; esperado %+v", cfg, want)
	}
}

func TestEnvironmentOverridesTheDefaults(t *testing.T) {
	cfg, err := config.Load(env(map[string]string{
		"RABBITMQ_URL":           "amqps://user:secret@broker.example.com:5671/vhost",
		"NOTIFICATIONS_QUEUE":    "outra.fila",
		"NOTIFICATIONS_PREFETCH": "3",
		"HTTP_PORT":              "9000",
		"LOG_LEVEL":              "debug",
	}))
	if err != nil {
		t.Fatal(err)
	}

	want := config.Config{
		RabbitMQURL: "amqps://user:secret@broker.example.com:5671/vhost",
		Queue:       "outra.fila",
		Prefetch:    3,
		HTTPPort:    "9000",
		LogLevel:    slog.LevelDebug,
	}
	if cfg != want {
		t.Errorf("config = %+v; esperado %+v", cfg, want)
	}
}

func TestInvalidValuesAreRefusedNamingTheVariable(t *testing.T) {
	cases := map[string]map[string]string{
		"RABBITMQ_URL":           {"RABBITMQ_URL": "http://rabbitmq:5672"},
		"NOTIFICATIONS_PREFETCH": {"NOTIFICATIONS_PREFETCH": "0"},
		"HTTP_PORT":              {"HTTP_PORT": "porta"},
		"LOG_LEVEL":              {"LOG_LEVEL": "verbose"},
	}
	for variable, values := range cases {
		t.Run(variable, func(t *testing.T) {
			_, err := config.Load(env(values))
			if err == nil || !strings.Contains(err.Error(), variable) {
				t.Fatalf("esperava um erro citando %s; veio %v", variable, err)
			}
		})
	}
}

func TestTheErrorNeverShowsThePasswordOfTheURL(t *testing.T) {
	_, err := config.Load(env(map[string]string{"RABBITMQ_URL": "http://user:segredo@rabbitmq:5672"}))
	if err == nil || strings.Contains(err.Error(), "segredo") {
		t.Fatalf("o erro não pode mostrar a senha: %v", err)
	}
}
