# Atalhos para o ambiente de desenvolvimento. Tudo roda dentro dos containers.

COMPOSE := docker compose
APP := $(COMPOSE) exec travel-orders-app

.PHONY: up down logs shell test lint fix stan deptrac qa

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
