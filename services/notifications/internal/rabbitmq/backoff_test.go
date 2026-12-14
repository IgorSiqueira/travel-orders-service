package rabbitmq_test

import (
	"testing"
	"time"

	"github.com/IgorSiqueira/travel-orders-service/services/notifications/internal/rabbitmq"
)

func TestReconnectionWaitDoublesUpToTheLimit(t *testing.T) {
	backoff := rabbitmq.Backoff{Initial: time.Second, Max: 30 * time.Second}

	want := []time.Duration{1, 2, 4, 8, 16, 30, 30}
	for attempt, seconds := range want {
		if got := backoff.Delay(attempt); got != seconds*time.Second {
			t.Errorf("tentativa %d: espera de %s; esperado %s", attempt, got, seconds*time.Second)
		}
	}
	if got := backoff.Delay(1000); got != 30*time.Second {
		t.Errorf("muitas tentativas: espera de %s; esperado o limite de 30s", got)
	}
}
