# Atalhos para o ambiente de desenvolvimento. Tudo roda dentro dos containers.

COMPOSE := docker compose
APP := $(COMPOSE) exec travel-orders-app

.PHONY: up down logs shell test lint fix stan deptrac qa token-admin token-solicitante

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

qa: lint stan deptrac test ## Roda todas as verificações do CI

token-admin: ## Imprime um token de acesso do Administrador de teste
	@$(TOKEN) administrador '$(TRAVEL_ADMIN_PASSWORD)'

token-solicitante: ## Imprime um token de acesso de Solicitante (SOLICITANTE=solicitante2 para o outro)
	@$(TOKEN) '$(SOLICITANTE)' '$(SOLICITANTE_PASSWORD)'
