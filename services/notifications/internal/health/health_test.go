package health_test

import (
	"net/http"
	"net/http/httptest"
	"testing"

	"github.com/IgorSiqueira/travel-orders-service/services/notifications/internal/health"
)

func get(t *testing.T, handler http.Handler, path string) *httptest.ResponseRecorder {
	t.Helper()
	response := httptest.NewRecorder()
	handler.ServeHTTP(response, httptest.NewRequestWithContext(t.Context(), http.MethodGet, path, nil))
	return response
}

func TestHealthIsOKWhileConnectedToRabbitMQ(t *testing.T) {
	response := get(t, health.Handler(func() bool { return true }), "/health")

	if response.Code != http.StatusOK {
		t.Errorf("status = %d; esperado 200", response.Code)
	}
	if body := response.Body.String(); body != `{"status":"ok","rabbitmq":"connected"}`+"\n" {
		t.Errorf("corpo inesperado: %s", body)
	}
	if contentType := response.Header().Get("Content-Type"); contentType != "application/json" {
		t.Errorf("Content-Type = %q", contentType)
	}
}

func TestHealthIsUnavailableWithoutTheConnection(t *testing.T) {
	response := get(t, health.Handler(func() bool { return false }), "/health")

	if response.Code != http.StatusServiceUnavailable {
		t.Errorf("status = %d; esperado 503", response.Code)
	}
	if body := response.Body.String(); body != `{"status":"unavailable","rabbitmq":"disconnected"}`+"\n" {
		t.Errorf("corpo inesperado: %s", body)
	}
}

func TestOtherPathsAreNotFound(t *testing.T) {
	if code := get(t, health.Handler(func() bool { return true }), "/").Code; code != http.StatusNotFound {
		t.Errorf("status = %d; esperado 404", code)
	}
}
