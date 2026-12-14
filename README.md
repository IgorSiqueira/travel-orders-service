# Pedidos de Viagem Corporativa

Microsserviços para gerenciar pedidos de viagem corporativa: o Solicitante pede, o Administrador aprova ou cancela e o Solicitante é notificado.

- **Pedidos de Viagem** (`services/travel-orders`): API REST em Laravel 13 (PHP 8.4) com MySQL 8.4, protegida por tokens do Keycloak 26.
- **Notificações** (`services/notifications`): serviço em Go que consome os eventos de Decisão (em construção).

O vocabulário do domínio está no [mapa de contextos](CONTEXT-MAP.md) e as decisões de arquitetura em [`docs/adr/`](docs/adr/) e em [`services/travel-orders/docs/adr/`](services/travel-orders/docs/adr/).

## Requisitos

Só o Docker (com Docker Compose). PHP, Composer, MySQL e Keycloak rodam dentro dos containers.

## Como rodar

```bash
docker compose up -d
```

Na primeira subida o container da API instala as dependências do Composer, cria o `.env` a partir do `.env.example`, gera a `APP_KEY`, roda as migrations e carrega o Catálogo de Destinos (seed). Acompanhe com `docker compose logs -f travel-orders-app` até aparecer `ready to handle connections`.

O Keycloak leva algumas dezenas de segundos para ficar pronto (`docker compose ps` mostra `healthy`). A API não espera por ele: enquanto não consegue buscar as chaves públicas do realm, as rotas de `/api/v1` respondem 503, e voltam a funcionar sozinhas quando o Keycloak sobe.

Com tudo no ar:

| O quê | Endereço |
|---|---|
| API de Pedidos de Viagem | http://localhost:8088/api/v1 |
| Health check | http://localhost:8088/health |
| MySQL (usuário `travel_orders`, senha `travel_orders`) | `localhost:3307` |
| Keycloak (console de administração: `admin` / `admin`) | http://localhost:8180 |

As portas podem ser trocadas pelas variáveis `TRAVEL_ORDERS_PORT`, `MYSQL_PORT` e `KEYCLOAK_PORT`.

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
| `make token-admin` | Imprime um token de acesso do Administrador de teste |
| `make token-solicitante` | Imprime um token de acesso de Solicitante (`SOLICITANTE=solicitante2` para o outro) |

## Autenticação

A identidade é do Keycloak ([ADR 0001](docs/adr/0001-identidade-delegada-ao-keycloak.md)): a API não tem usuários nem login. Toda rota de `/api/v1` exige o cabeçalho `Authorization: Bearer <token>` com um token de acesso do realm `travel-orders`; sem ele, ou com um token expirado, adulterado ou emitido para outro lugar, a resposta é 401. O `/health` continua público.

Na subida, o Keycloak importa o realm de [`docker/keycloak/travel-orders-realm.json`](docker/keycloak/travel-orders-realm.json), com o client `travel-orders-api` e três pessoas de teste:

| Usuário | Senha | Quem é |
|---|---|---|
| `administrador` | `administrador` | Ana Lima, Administradora (papel de realm `travel-admin`) |
| `solicitante1` | `solicitante1` | Bruno Costa, Solicitante |
| `solicitante2` | `solicitante2` | Carla Dias, Solicitante |

As senhas podem ser trocadas pelas variáveis `TRAVEL_ADMIN_PASSWORD`, `TRAVEL_REQUESTER1_PASSWORD` e `TRAVEL_REQUESTER2_PASSWORD` (no ambiente ou num `.env` na raiz, que o `docker compose` e o `make` leem), aplicadas só na primeira importação do realm (para reimportar, apague o volume com `docker compose down -v`).

### Obter e usar um token

```bash
TOKEN=$(make -s token-admin)
curl -H "Authorization: Bearer $TOKEN" 'http://localhost:8088/api/v1/destinations?q=sao%20paulo'
```

Use `make -s token-solicitante` para um Solicitante. O token vale 1 hora; depois disso a API responde 401 e basta pedir outro.

Para pedir o token sem o `make`, com qualquer cliente HTTP:

```bash
curl -s http://localhost:8180/realms/travel-orders/protocol/openid-connect/token \
  -d grant_type=password -d client_id=travel-orders-api \
  -d username=solicitante1 -d password=solicitante1
```

O token vem no campo `access_token` da resposta.

### URL pública e URL interna do Keycloak

A API confere se o `iss` do token é exatamente a URL pública do Keycloak (`KEYCLOAK_PUBLIC_URL`, por padrão `http://localhost:8180`, e em produção `https://travel-auth.wizardtech.com.br`), mas busca as chaves públicas pela rede interna do compose (`KEYCLOAK_INTERNAL_URL`, `http://keycloak:8080`). O Keycloak tem o hostname fixado na URL pública, então o `iss` é o mesmo seja o token pedido pelo `localhost` ou de dentro da rede. Se trocar a porta ou o endereço do Keycloak, defina `KEYCLOAK_PUBLIC_URL` para os dois serviços lerem o mesmo valor. Um token recusado aparece no log da API com o motivo (por exemplo, o `iss` recebido e o esperado).

## Testes

Os testes rodam dentro do container, contra o banco `travel_orders_test` do MySQL do compose. Não precisam do Keycloak no ar: assinam os próprios tokens com um par de chaves gerado no teste e respondem ao JWKS com um falso.

```bash
make test
```

## Catálogo de Destinos

O Destino de um Pedido de Viagem é sempre um município do Catálogo de Destinos, que tem todos os municípios do IBGE (código IBGE, nome e UF). O seed carrega o catálogo do arquivo versionado [`database/data/destinations.csv`](services/travel-orders/database/data/destinations.csv), sem acessar a rede; o comando que gerou o arquivo a partir da API de localidades do IBGE está no `DestinationCatalogSeeder`.

A busca exige token de acesso (veja [Autenticação](#autenticação)), ignora acentos e maiúsculas e devolve até 20 cidades, primeiro as que começam com o texto:

```bash
curl -H "Authorization: Bearer $(make -s token-solicitante)" 'http://localhost:8088/api/v1/destinations?q=sao%20paulo'
```

```json
{"data":[{"id":3550308,"name":"São Paulo","state":"SP","label":"São Paulo - SP"}, ...]}
```

O texto da busca (`q`) precisa ter ao menos 2 caracteres; do contrário a resposta é 422.

## Pedidos de Viagem

O Solicitante cria um Pedido de Viagem com o código IBGE do Destino, a Ida e, opcionalmente, a Volta. Nome e e-mail do Solicitante vêm do token, nunca do corpo da requisição. Datas precisam estar em ISO 8601 com fuso horário e voltam sempre em UTC:

```bash
TOKEN=$(make -s token-solicitante)
curl -s -X POST http://localhost:8088/api/v1/travel-orders \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"destination_id":3550308,"departure_at":"2027-03-15T09:30:00-03:00","return_at":"2027-03-20T18:00:00-03:00"}'
```

A resposta é 201, com o cabeçalho `Location` apontando para o pedido:

```json
{"data":{"id":"0b6c…","requester":{"id":"…","name":"Bruno Costa","email":"bruno.costa@example.com"},
 "destination":{"id":3550308,"name":"São Paulo","state":"SP"},
 "departure_at":"2027-03-15T12:30:00Z","return_at":"2027-03-20T21:00:00Z",
 "status":"requested","decision":null,"created_at":"…","updated_at":"…"}}
```

`GET /api/v1/travel-orders/{id}` devolve o pedido no mesmo formato. Um Solicitante que consulta o pedido de outra pessoa recebe 404, como se ele não existisse; o Administrador consulta qualquer pedido. Destino fora do Catálogo, Ida ausente ou que não está no futuro, Volta igual ou anterior à Ida e datas sem fuso respondem 422, com o erro em cada campo.

### Editar

Enquanto o pedido está Solicitado, o próprio Solicitante altera Destino, Ida e Volta com `PATCH /api/v1/travel-orders/{id}`, enviando só o que muda. Campo ausente fica como está; `"return_at": null` remove a Volta e um `return_at` num pedido só de ida inclui a Volta:

```bash
curl -s -X PATCH http://localhost:8088/api/v1/travel-orders/$ID \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"destination_id":3304557,"return_at":null}'
```

A resposta é 200, com o pedido atualizado no mesmo formato. Valem as validações da criação, conferidas no pedido resultante: uma Ida que já passou precisa ser trocada por uma no futuro, e uma Ida nova precisa continuar antes da Volta atual. Pedido Aprovado ou Cancelado responde 409. Pedido de outra pessoa responde 404, também para o Administrador, que vê os pedidos alheios mas não os edita.

### Decisão

O Administrador aprova ou cancela um pedido Solicitado com `POST /api/v1/travel-orders/{id}/approve` ou `POST /api/v1/travel-orders/{id}/cancel`, sem corpo. A resposta é 200 com o pedido no mesmo formato, já com o novo `status` (`approved` ou `cancelled`) e a `decision` preenchida (`decided_by` com `id` e `name`, e `decided_at`):

```bash
curl -s -X POST http://localhost:8088/api/v1/travel-orders/<id>/approve -H "Authorization: Bearer $(make -s token-admin)"
```

Quem não tem o papel `travel-admin` recebe 403, assim como o Administrador que tenta decidir sobre um pedido do qual é o Solicitante. Aprovado e Cancelado são finais: decidir sobre um pedido que não está mais Solicitado responde 409.

Cada Decisão grava, na mesma transação, um evento `TravelOrderApproved` ou `TravelOrderCancelled` na tabela `outbox_events` ([ADR 0002](docs/adr/0002-notificacao-por-eventos-com-outbox.md)), pendente até o relay publicá-lo no RabbitMQ. O formato do evento é o contrato em [`contracts/events/`](contracts/events/).

## Erros da API

Todo erro é devolvido no formato [RFC 9457 Problem Details](https://www.rfc-editor.org/rfc/rfc9457) (`application/problem+json`), com `title` e `detail` em português.

## CI

O GitHub Actions roda Pint, PHPStan, Deptrac e PHPUnit em cada pull request e em cada push na `main`.
