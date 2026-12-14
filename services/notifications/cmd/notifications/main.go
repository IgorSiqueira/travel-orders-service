// Comando notifications: consome as Decisões sobre Pedidos de Viagem do RabbitMQ e registra a
// Notificação de cada uma no log. Com o argumento healthcheck, consulta o próprio GET /health e
// sai com 0 ou 1, para o health check do container (a imagem distroless não tem curl).
package main

import (
	"context"
	"errors"
	"fmt"
	"log/slog"
	"net/http"
	"os"
	"os/signal"
	"syscall"
	"time"

	"github.com/IgorSiqueira/travel-orders-service/services/notifications/internal/config"
	"github.com/IgorSiqueira/travel-orders-service/services/notifications/internal/health"
	"github.com/IgorSiqueira/travel-orders-service/services/notifications/internal/notification"
	"github.com/IgorSiqueira/travel-orders-service/services/notifications/internal/rabbitmq"
)

func main() {
	cfg, err := config.Load(os.LookupEnv)
	if err != nil {
		fmt.Fprintln(os.Stderr, "configuração inválida:", err)
		os.Exit(2)
	}

	if len(os.Args) > 1 && os.Args[1] == "healthcheck" {
		os.Exit(healthcheck(cfg.HTTPPort))
	}

	logger := slog.New(slog.NewJSONHandler(os.Stdout, &slog.HandlerOptions{Level: cfg.LogLevel})).
		With(slog.String("service", "notifications"))
	slog.SetDefault(logger)

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()

	consumer := &rabbitmq.Consumer{
		URL:      cfg.RabbitMQURL,
		Queue:    cfg.Queue,
		Prefetch: cfg.Prefetch,
		Handler:  notification.NewHandler(logger),
		Logger:   logger,
		Backoff:  rabbitmq.Backoff{Initial: time.Second, Max: 30 * time.Second},
	}

	server := &http.Server{
		Addr:              ":" + cfg.HTTPPort,
		Handler:           health.Handler(consumer.Connected),
		ReadHeaderTimeout: 5 * time.Second,
	}
	go func() {
		if err := server.ListenAndServe(); err != nil && !errors.Is(err, http.ErrServerClosed) {
			logger.Error("O servidor do health check parou", slog.String("error", err.Error()))
			stop()
		}
	}()

	logger.Info("Serviço de Notificações no ar", slog.String("health", "http://0.0.0.0:"+cfg.HTTPPort+"/health"))
	consumer.Run(ctx)

	shutdownCtx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
	defer cancel()
	_ = server.Shutdown(shutdownCtx)
	logger.Info("Serviço de Notificações encerrado")
}

// healthcheck consulta o GET /health do processo que está rodando no container.
func healthcheck(port string) int {
	ctx, cancel := context.WithTimeout(context.Background(), 3*time.Second)
	defer cancel()
	request, err := http.NewRequestWithContext(ctx, http.MethodGet, "http://127.0.0.1:"+port+"/health", nil)
	if err != nil {
		return 1
	}
	response, err := http.DefaultClient.Do(request)
	if err != nil {
		return 1
	}
	defer response.Body.Close()
	if response.StatusCode != http.StatusOK {
		return 1
	}
	return 0
}
