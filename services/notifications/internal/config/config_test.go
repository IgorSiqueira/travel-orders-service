package config_test

import (
	"log/slog"
	"strings"
	"testing"

	amqp "github.com/rabbitmq/amqp091-go"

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
		"RABBITMQ_URL":           "amqps://broker.example.com:5671/vhost",
		"RABBITMQ_USER":          "notificacoes",
		"RABBITMQ_PASSWORD":      "secret",
		"NOTIFICATIONS_QUEUE":    "outra.fila",
		"NOTIFICATIONS_PREFETCH": "3",
		"HTTP_PORT":              "9000",
		"LOG_LEVEL":              "debug",
	}))
	if err != nil {
		t.Fatal(err)
	}

	want := config.Config{
		RabbitMQURL: "amqps://notificacoes:secret@broker.example.com:5671/vhost",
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

// Usuário e senha ficam fora da URL, em variáveis próprias, porque o compose não codifica
// caracteres especiais: uma senha com @, /, # ou % quebraria a URL montada lá.
func TestCredentialsWithSpecialCharactersAreEncodedIntoTheURL(t *testing.T) {
	const user, password = "notifica@ções", "p@ss/w#rd%25 :?"
	cfg, err := config.Load(env(map[string]string{"RABBITMQ_USER": user, "RABBITMQ_PASSWORD": password}))
	if err != nil {
		t.Fatal(err)
	}

	uri, err := amqp.ParseURI(cfg.RabbitMQURL)
	if err != nil {
		t.Fatalf("a URL montada deveria ser válida: %v", err)
	}
	if uri.Username != user || uri.Password != password || uri.Host != "rabbitmq" || uri.Port != 5672 {
		t.Errorf("URL montada errada: usuário %q, senha %q, host %q, porta %d", uri.Username, uri.Password, uri.Host, uri.Port)
	}
}

func TestURLWithCredentialsIsRefusedWithoutShowingThePassword(t *testing.T) {
	_, err := config.Load(env(map[string]string{"RABBITMQ_URL": "amqp://user:segredo@rabbitmq:5672/"}))

	if err == nil || !strings.Contains(err.Error(), "RABBITMQ_USER") {
		t.Fatalf("esperava um erro mandando usar RABBITMQ_USER e RABBITMQ_PASSWORD; veio %v", err)
	}
	if strings.Contains(err.Error(), "segredo") {
		t.Fatalf("o erro não pode mostrar a senha: %v", err)
	}
}

func TestInvalidURLErrorNeverShowsThePassword(t *testing.T) {
	_, err := config.Load(env(map[string]string{"RABBITMQ_URL": "http://rabbitmq:5672", "RABBITMQ_PASSWORD": "segredo"}))
	if err == nil || strings.Contains(err.Error(), "segredo") {
		t.Fatalf("o erro não pode mostrar a senha: %v", err)
	}
}
