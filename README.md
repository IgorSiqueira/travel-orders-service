# Pedidos de Viagem Corporativa

Microsserviços para gerenciar pedidos de viagem corporativa: o Solicitante pede, o Administrador aprova ou cancela e o Solicitante é notificado.

- **Pedidos de Viagem** (`services/travel-orders`): API REST em Laravel 13 (PHP 8.4) com MySQL 8.4.
- **Notificações** (`services/notifications`): serviço em Go que consome os eventos de Decisão (em construção).

O vocabulário do domínio está no [mapa de contextos](CONTEXT-MAP.md) e as decisões de arquitetura em [`docs/adr/`](docs/adr/) e em [`services/travel-orders/docs/adr/`](services/travel-orders/docs/adr/).

## Requisitos

Só o Docker (com Docker Compose). PHP, Composer e MySQL rodam dentro dos containers.

## Como rodar

```bash
docker compose up -d
```

Na primeira subida o container da API instala as dependências do Composer, cria o `.env` a partir do `.env.example`, gera a `APP_KEY`, roda as migrations e carrega o Catálogo de Destinos (seed). Acompanhe com `docker compose logs -f travel-orders-app` até aparecer `ready to handle connections`.

Com tudo no ar:

| O quê | Endereço |
|---|---|
| API de Pedidos de Viagem | http://localhost:8088/api/v1 |
| Health check | http://localhost:8088/health |
| MySQL (usuário `travel_orders`, senha `travel_orders`) | `localhost:3307` |

As portas podem ser trocadas pelas variáveis `TRAVEL_ORDERS_PORT` e `MYSQL_PORT`.

## Atalhos

| Comando | O que faz |
|---|---|
| `make up` | Sobe todos os serviços (reconstruindo as imagens) |
| `make down` | Derruba os serviços, mantendo os dados |
| `make logs` | Acompanha os logs |
| `make shell` | Abre um shell no container da API |
| `make test` | Roda os testes do PHPUnit |
| `make lint` / `make fix` | Verifica / corrige a formatação com o Pint |
| `make stan` | Roda o PHPStan (nível 8, com Larastan) |
| `make deptrac` | Verifica as regras de dependência entre as camadas do DDD |
| `make qa` | Roda tudo o que o CI roda |

## Testes

Os testes rodam dentro do container, contra o banco `travel_orders_test` do MySQL do compose:

```bash
make test
```

## Catálogo de Destinos

O Destino de um Pedido de Viagem é sempre um município do Catálogo de Destinos, que tem todos os municípios do IBGE (código IBGE, nome e UF). O seed carrega o catálogo do arquivo versionado [`database/data/destinations.csv`](services/travel-orders/database/data/destinations.csv), sem acessar a rede; o comando que gerou o arquivo a partir da API de localidades do IBGE está no `DestinationCatalogSeeder`.

A busca ignora acentos e maiúsculas e devolve até 20 cidades, primeiro as que começam com o texto:

```bash
curl 'http://localhost:8088/api/v1/destinations?q=sao%20paulo'
```

```json
{"data":[{"id":3550308,"name":"São Paulo","state":"SP","label":"São Paulo - SP"}, ...]}
```

O texto da busca (`q`) precisa ter ao menos 2 caracteres; do contrário a resposta é 422.

## Erros da API

Todo erro é devolvido no formato [RFC 9457 Problem Details](https://www.rfc-editor.org/rfc/rfc9457) (`application/problem+json`), com `title` e `detail` em português.

## CI

O GitHub Actions roda Pint, PHPStan, Deptrac e PHPUnit em cada pull request e em cada push na `main`.
