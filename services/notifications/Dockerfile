# Serviço de Notificações: compila o binário estático e o roda numa imagem distroless (sem shell).

FROM golang:1.27 AS build
WORKDIR /src
COPY go.mod go.sum ./
RUN go mod download
COPY cmd ./cmd
COPY internal ./internal
RUN CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" -o /out/notifications ./cmd/notifications

FROM gcr.io/distroless/static-debian13:nonroot
COPY --from=build /out/notifications /notifications
EXPOSE 8080
# A imagem não tem curl: o próprio binário consulta o GET /health.
HEALTHCHECK --interval=10s --timeout=5s --start-period=10s --retries=3 CMD ["/notifications", "healthcheck"]
ENTRYPOINT ["/notifications"]
