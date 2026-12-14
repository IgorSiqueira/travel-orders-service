# Atalhos para o ambiente de desenvolvimento. Tudo roda dentro dos containers.

COMPOSE := docker compose
APP := $(COMPOSE) exec travel-orders-app

.PHONY: up down logs shell test lint fix stan deptrac qa token-admin token-solicitante go-test go-lint openapi-lint insomnia

# Usuários de teste do realm importado no Keycloak (docker/keycloak/travel-orders-realm.json).
# Lê o mesmo .env da raiz que o docker compose lê, para as senhas trocadas valerem também aqui.
-include .env
SOLICITANTE ?= solicitante1
TRAVEL_ADMIN_PASSWORD ?= administrador
TRAVEL_REQUESTER1_PASSWORD ?= solicitante1
TRAVEL_REQUESTER2_PASSWORD ?= solicitante2
SOLICITANTE_PASSWORD ?= $(if $(filter solicitante2,$(SOLICITANTE)),$(TRAVEL_REQUESTER2_PASSWORD),$(TRAVEL_REQUESTER1_PASSWORD))

# Pede um token de acesso ao Keycloak de dentro do container da API e imprime só o token.
TOKEN := $(COMPOSE) exec -T travel-orders-app sh docker/php/keycloak-token.sh

up: ## Sobe todos os serviços em segundo plano
	$(COMPOSE) up -d --build

down: ## Derruba os serviços (mantém os volumes)
	$(COMPOSE) down

logs: ## Acompanha os logs de todos os serviços
	$(COMPOSE) logs -f

shell: ## Abre um shell no container da API de Pedidos de Viagem
	$(APP) sh

test: ## Roda a suíte de testes do PHPUnit
	$(APP) php artisan test

lint: ## Verifica a formatação com o Pint
	$(APP) vendor/bin/pint --test

fix: ## Corrige a formatação com o Pint
	$(APP) vendor/bin/pint

stan: ## Roda a análise estática do PHPStan
	$(APP) vendor/bin/phpstan analyse --memory-limit=1G

deptrac: ## Verifica as regras de dependência entre camadas
	$(APP) vendor/bin/deptrac analyse

qa: lint stan deptrac test go-lint go-test openapi-lint ## Roda todas as verificações do CI

token-admin: ## Imprime um token de acesso do Administrador de teste
	@$(TOKEN) administrador '$(TRAVEL_ADMIN_PASSWORD)'

token-solicitante: ## Imprime um token de acesso de Solicitante (SOLICITANTE=solicitante2 para o outro)
	@$(TOKEN) '$(SOLICITANTE)' '$(SOLICITANTE_PASSWORD)'

# Notificações (Go): rodam em containers descartáveis, porque a máquina não precisa ter Go.
# O repositório inteiro é montado porque o teste de contrato lê o schema de contracts/.
GO_IMAGE := golang:1.27
# Mesma versão do job das Notificações em .github/workflows/ci.yml; troque nos dois lugares.
GOLANGCI_LINT_IMAGE := golangci/golangci-lint:v2.16.0
GO_RUN := docker run --rm -v "$(CURDIR)":/repo -v travel-orders-service-go-mod:/go/pkg/mod \
	-v travel-orders-service-go-cache:/root/.cache -w /repo/services/notifications

go-test: ## Roda os testes das Notificações (Go)
	$(GO_RUN) $(GO_IMAGE) go test -race ./...

go-lint: ## Roda o golangci-lint nas Notificações (Go)
	$(GO_RUN) $(GOLANGCI_LINT_IMAGE) golangci-lint run ./...

# Especificação OpenAPI (docs/openapi.yaml), validada com o Redocly CLI num container descartável,
# pelas regras do redocly.yaml. Mesma versão do job do OpenAPI em .github/workflows/ci.yml; troque nos dois lugares.
REDOCLY_IMAGE := redocly/cli:2.91.0

openapi-lint: ## Valida a especificação OpenAPI da API de Pedidos de Viagem
	docker run --rm -v "$(CURDIR)":/repo:ro -w /repo $(REDOCLY_IMAGE) lint

# Coleção do Insomnia (docs/insomnia.yaml), gerada da especificação OpenAPI. Rode depois de mudar o
# docs/openapi.yaml; o CI recusa a coleção desatualizada.
PYTHON_IMAGE := python:3.13-slim
PYYAML_VERSION := 6.0.3

insomnia: ## Gera a coleção do Insomnia a partir da especificação OpenAPI
	docker run --rm -v "$(CURDIR)":/repo -w /repo $(PYTHON_IMAGE) sh -c \
		'pip install -q --root-user-action=ignore --disable-pip-version-check pyyaml==$(PYYAML_VERSION) && python -I scripts/insomnia-collection.py docs/openapi.yaml docs/insomnia.yaml'
