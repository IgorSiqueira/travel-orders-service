# Pedidos de Viagem Corporativa

Microsserviços para gerenciar pedidos de viagem corporativa: o Solicitante pede, o Administrador aprova ou cancela e o Solicitante é notificado.

- **Pedidos de Viagem** (`services/travel-orders`): API REST em Laravel 13 (PHP 8.4) com MySQL 8.4, protegida por tokens do Keycloak 26.
- **Notificações** (`services/notifications`): serviço em Go 1.27 que consome os eventos de Decisão do RabbitMQ e registra a Notificação ao Solicitante (envio simulado, no log).

O vocabulário do domínio está no [mapa de contextos](CONTEXT-MAP.md) e as decisões de arquitetura em [`docs/adr/`](docs/adr/) e em [`services/travel-orders/docs/adr/`](services/travel-orders/docs/adr/).

Em produção a demonstração roda no Coolify, atrás do túnel da Cloudflare, nos subdomínios `travel-*.wizardtech.com.br`; o compose de produção, as variáveis de ambiente e o roteiro de deploy estão em [`docs/deploy.md`](docs/deploy.md).

## Demonstração online

A demonstração está no ar e aberta: as senhas abaixo são públicas, de propósito, para quem quiser ver o sistema funcionando. Os dados são compartilhados com os outros visitantes e podem ser apagados a qualquer momento.

| O quê | Endereço | Usuário | Senha |
|---|---|---|---|
| API de Pedidos de Viagem | `https://travel-api.wizardtech.com.br/api/v1` | (token do Keycloak, veja abaixo) | |
| Administradora (Ana Lima): vê e decide todos os pedidos | realm `travel-orders` | `administrador` | `administrador` |
| Solicitante (Bruno Costa) | realm `travel-orders` | `solicitante1` | `solicitante1` |
| Solicitante (Carla Dias) | realm `travel-orders` | `solicitante2` | `solicitante2` |
| Console do Keycloak | https://travel-auth.wizardtech.com.br/admin/ | `admin` | `admin` |
| Painel do RabbitMQ (eventos de Decisão) | https://travel-rabbitmq.wizardtech.com.br | `admin` | `admin` |
| Logs de todos os serviços (Dozzle) | https://travel-logs.wizardtech.com.br | `admin` | `admin` |
| Saúde das Notificações | https://travel-notifications.wizardtech.com.br/health | | |

O fluxo completo, do pedido à Notificação, com `curl`:

```bash
token() {
  curl -s https://travel-auth.wizardtech.com.br/realms/travel-orders/protocol/openid-connect/token \
    -d grant_type=password -d client_id=travel-orders-api -d username="$1" -d password="$1" \
    | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p'
}
API=https://travel-api.wizardtech.com.br/api/v1

# A Solicitante pede uma viagem para São Paulo (código IBGE 3550308)
ID=$(curl -s -X POST $API/travel-orders \
  -H "Authorization: Bearer $(token solicitante2)" -H 'Content-Type: application/json' \
  -d '{"destination_id":3550308,"departure_at":"2027-03-15T09:30:00-03:00","return_at":"2027-03-20T18:00:00-03:00"}' \
  | sed -n 's/^{"data":{"id":"\([^"]*\)".*/\1/p')

# A Administradora aprova
curl -s -X POST $API/travel-orders/$ID/approve -H "Authorization: Bearer $(token administrador)"

# A Solicitante vê o pedido aprovado
curl -s $API/travel-orders/$ID -H "Authorization: Bearer $(token solicitante2)"
```

Depois da aprovação, a Notificação à Solicitante aparece no Dozzle, no container `notifications`, e o evento de Decisão passa pela exchange `travel-orders` no painel do RabbitMQ. O token vale 15 minutos. As demais rotas (listar, editar, cancelar, buscar destinos) estão descritas abaixo: troque `http://localhost:8088` por `https://travel-api.wizardtech.com.br` e `make -s token-…` pela função `token` acima.

Para usar a API num cliente HTTP em vez do `curl`, importe a coleção pronta no Insomnia (veja [Especificação OpenAPI e Insomnia](#especificação-openapi-e-insomnia)).

Como as contas são compartilhadas, não troque as senhas: os outros visitantes deixariam de entrar. Se a demonstração quebrar, o roteiro para restaurá-la está em [`docs/deploy.md`](docs/deploy.md#restaurar-a-demonstração).

## Requisitos

Só o Docker (com Docker Compose). PHP, Composer, Go, MySQL, Keycloak e RabbitMQ rodam dentro dos containers.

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
| Painel do RabbitMQ (`travel` / `travel`) | http://localhost:15672 |
| RabbitMQ (AMQP) | `localhost:5672` |
| Health check das Notificações | http://localhost:8089/health |

As portas podem ser trocadas pelas variáveis `TRAVEL_ORDERS_PORT`, `MYSQL_PORT`, `KEYCLOAK_PORT`, `RABBITMQ_PORT`, `RABBITMQ_MANAGEMENT_PORT` e `NOTIFICATIONS_PORT`.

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
| `make go-test` | Roda os testes das Notificações (Go), num container descartável |
| `make go-lint` | Roda o golangci-lint nas Notificações |
| `make openapi-lint` | Valida a [especificação OpenAPI](docs/openapi.yaml) com o Redocly CLI, num container descartável |
| `make insomnia` | Gera a [coleção do Insomnia](docs/insomnia.yaml) a partir da especificação OpenAPI |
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

### Listar

`GET /api/v1/travel-orders` lista os pedidos que a Pessoa pode ver: o Solicitante só os próprios, o Administrador os de todos. Os filtros vão na query string, podem ser combinados e parâmetro vazio vale como não informado:

| Parâmetro | O que faz |
|---|---|
| `status` | Status do pedido: `requested`, `approved` ou `cancelled` |
| `destination_id` | Código IBGE do Destino |
| `destination` | Parte do nome do Destino, ignorando acentos e maiúsculas (`sao paulo` encontra São Paulo) |
| `created_from` / `created_to` | Faixa da data de criação, com os limites incluídos |
| `travel_from` / `travel_to` | Faixa do período da viagem, com os limites incluídos: um pedido com Volta entra se a Ida for até a data final da faixa e a Volta a partir da data inicial; um pedido só de ida entra se a Ida estiver dentro da faixa |
| `requester_id` | Solicitante (`sub` do Keycloak). Feito para o Administrador; para o Solicitante só restringe os próprios pedidos, nunca mostra os de outra pessoa |
| `sort` | `created_at` (padrão, do mais recente para o mais antigo) ou `departure_at` (pela Ida, das próximas viagens para as mais distantes) |
| `page` / `per_page` | Página e itens por página (padrão 15, máximo 100) |

As datas seguem o formato da criação, ISO 8601 com fuso horário. Na query string o `+` de um fuso positivo precisa ir codificado como `%2B`; `Z` e fusos negativos podem ir como estão:

```bash
curl -s -H "Authorization: Bearer $TOKEN" \
  'http://localhost:8088/api/v1/travel-orders?destination=sao%20paulo&travel_from=2027-03-01T00:00:00-03:00&travel_to=2027-03-31T23:59:59-03:00&sort=departure_at'
```

```json
{"data":[{"id":"0b6c…","destination":{"id":3550308,"name":"São Paulo","state":"SP"}, …}],
 "links":{"first":"…?page=1","last":"…?page=1","prev":null,"next":null},
 "meta":{"current_page":1,"per_page":15,"total":1,"last_page":1}}
```

Os links de navegação mantêm os filtros da consulta. Valor inválido em qualquer parâmetro (status desconhecido, data sem fuso, data final de uma faixa antes da inicial, `per_page` acima de 100) responde 422, com o erro em cada campo.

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

## Eventos de Decisão no RabbitMQ

O serviço `travel-orders-relay` do compose (`php artisan outbox:relay`) publica no RabbitMQ os eventos pendentes do outbox, em lotes e na ordem em que foram gravados ([ADR 0002](docs/adr/0002-notificacao-por-eventos-com-outbox.md)):

- Cada evento vai para a exchange topic `travel-orders` com a routing key do tipo dele (`travel_order.approved` ou `travel_order.cancelled`). A mensagem é o envelope JSON do contrato, persistente, com o `event_id` como `message_id` e no header `x-deduplication-header`, e o tipo do evento em `type`.
- O evento só é marcado como publicado (`published_at`) depois da confirmação do RabbitMQ (publisher confirms). Se o RabbitMQ estiver fora do ar, o evento continua pendente, a coluna `attempts` conta as tentativas e o relay tenta de novo com espera crescente (1 s, 2 s, 4 s… até 30 s). A Decisão não espera nada disso: a API responde normalmente com o RabbitMQ fora do ar.
- Os lotes são lidos com `FOR UPDATE SKIP LOCKED`, então dá para rodar mais de um relay sem publicar o mesmo evento duas vezes.
- Se o relay cair entre a confirmação e a marcação, o evento sai de novo. A fila das Notificações tem a deduplicação do plugin [`rabbitmq-message-deduplication`](https://github.com/noxdafox/rabbitmq-message-deduplication) ativada: enquanto a primeira mensagem ainda está na fila, a repetição é recusada e vai para a `notifications.dlq` (com `x-first-death-reason` igual a `maxlen`), e o relay marca o evento como publicado.

O RabbitMQ 4.3 roda numa imagem própria ([`docker/rabbitmq/`](docker/rabbitmq/)) com o plugin de deduplicação 0.8.0 e o painel de gerenciamento. A topologia é declarada pelo arquivo de definições [`docker/rabbitmq/definitions.json`](docker/rabbitmq/definitions.json), importado na subida:

| O quê | Configuração |
|---|---|
| Exchange `travel-orders` | topic, durável |
| Fila `notifications.travel-order-decisions` | classic, durável, ligada a `travel_order.approved` e `travel_order.cancelled`, com deduplicação (`x-message-deduplication`) e dead-letter para `notifications.dlq` pela exchange padrão. É classic porque o plugin não deduplica filas quorum |
| Fila `notifications.dlq` | classic, durável: mensagens que as Notificações não conseguem interpretar e repetições descartadas pela deduplicação |

O usuário dos serviços vem das variáveis `RABBITMQ_USER` e `RABBITMQ_PASSWORD` (padrão `travel` / `travel`), acrescentado ao arquivo de definições a cada subida do container, com a senha guardada como hash, porque o RabbitMQ não cria o usuário padrão quando importa definições. Em produção, o relay e as Notificações têm cada um o próprio usuário, só com a permissão de que precisam (`RABBITMQ_PUBLISHER_USER` e `RABBITMQ_CONSUMER_USER`; veja [`docs/deploy.md`](docs/deploy.md)). Trocar a senha vale na próxima subida do RabbitMQ (`docker compose up -d`), sem perder as mensagens; o relay lê as mesmas variáveis, à parte da URL (`RABBITMQ_URL`), então a senha pode ter qualquer caractere. O nome do usuário aceita letras, números, ponto, hífen e sublinhado.

O relay roda o código montado do host: depois de mudar o código dele, reinicie com `docker compose restart travel-orders-relay`. Os logs (JSON) mostram cada evento publicado ou pendente: `docker compose logs -f travel-orders-relay`.

### Ver as mensagens no painel

1. Aprove ou cancele um pedido (veja [Decisão](#decisão)).
2. Abra o painel em http://localhost:15672 e entre com `travel` / `travel`.
3. Em **Queues and Streams**, a fila `notifications.travel-order-decisions` mostra a mensagem em **Ready** (enquanto ninguém a consome). Com as [Notificações](#notificações) no ar, a mensagem é consumida na hora; para vê-la parada na fila, pare antes o consumidor com `docker compose stop notifications` e suba de novo com `docker compose start notifications`.
4. Clique na fila, abra a seção **Get messages**, escolha **Ack Mode: Nack message requeue true** e clique em **Get Message(s)**: aparecem a routing key, as propriedades (`message_id`, `type`, `x-deduplication-header`) e o evento em JSON, e a mensagem volta para a fila.

Para ver o relay segurando os eventos com o RabbitMQ fora do ar: `docker compose stop rabbitmq`, aprove um pedido, acompanhe as novas tentativas em `docker compose logs -f travel-orders-relay` e suba de novo com `docker compose start rabbitmq`; a mensagem chega à fila logo depois.

## Notificações

O serviço de Notificações ([ADR 0004](docs/adr/0004-notificacoes-em-go.md)) consome a fila `notifications.travel-order-decisions`, ligada à exchange `travel-orders` pelas routing keys `travel_order.approved` e `travel_order.cancelled`. Para cada Decisão, registra no log a Notificação ao Destinatário, o Solicitante do pedido; por enquanto o envio é simulado e nada sai por e-mail. A fila, a exchange e a fila de mensagens mortas são declaradas pelas definições do RabbitMQ, não pelo serviço.

### Ver a Notificação no log após uma Decisão

Com tudo no ar, crie um pedido como Solicitante e aprove como Administrador:

```bash
ID=$(curl -s -X POST http://localhost:8088/api/v1/travel-orders \
  -H "Authorization: Bearer $(make -s token-solicitante)" -H 'Content-Type: application/json' \
  -d '{"destination_id":3550308,"departure_at":"2027-03-15T09:30:00-03:00","return_at":"2027-03-20T18:00:00-03:00"}' \
  | grep -o '"id":"[^"]*"' | head -1 | cut -d'"' -f4)
curl -s -X POST http://localhost:8088/api/v1/travel-orders/$ID/approve -H "Authorization: Bearer $(make -s token-admin)"
docker compose logs -f notifications
```

Assim que o relay publica o evento, aparece uma linha JSON como esta (quebrada aqui para leitura):

```json
{"time":"…","level":"INFO","msg":"Notificação registrada (envio simulado)","service":"notifications",
 "event_id":"0b6f3a52-…","event_type":"TravelOrderApproved","decision":"approved","travel_order_id":"5f0c6b1e-…",
 "destination":{"id":3550308,"name":"São Paulo","state":"SP"},
 "departure_at":"2027-03-15T12:30:00Z","return_at":"2027-03-20T21:00:00Z",
 "recipient":{"name":"Bruno Costa","email":"bruno.costa@example.com"},
 "text":"Bruno Costa, seu Pedido de Viagem para São Paulo - SP (Ida em 15/03/2027 12:30 UTC, Volta em 20/03/2027 21:00 UTC) foi Aprovado."}
```

No pedido só de ida, `return_at` vem `null`; num cancelamento, `event_type` é `TravelOrderCancelled` e `decision` é `cancelled`. Para ver só as Notificações: `docker compose logs notifications | grep 'Notificação registrada'`.

### Como o serviço se comporta

- A mensagem só é confirmada (`ack`) depois que a Notificação está no log. Se o serviço cair no meio, o RabbitMQ entrega a mensagem de novo.
- Mensagem que não segue o [contrato do evento](contracts/events/) (JSON inválido, tipo desconhecido, campos faltando ou fora do formato) é rejeitada sem reenfileirar e vai para a fila `notifications.dlq`, com uma linha `WARN` no log dizendo o motivo. Campos a mais, que o schema não prevê, são ignorados, para um campo novo em Pedidos de Viagem não mandar Decisões válidas para a fila de mensagens mortas. Na `notifications.dlq` essas mensagens aparecem com o cabeçalho `x-first-death-reason` igual a `rejected`; as que vêm com `maxlen` são repetições do mesmo evento descartadas pela deduplicação do RabbitMQ antes de chegar ao serviço.
- O serviço não deduplica: a entrega única é garantida pelo relay e pelo plugin de deduplicação do RabbitMQ ([ADR 0002](docs/adr/0002-notificacao-por-eventos-com-outbox.md)).
- O RabbitMQ entrega no máximo `NOTIFICATIONS_PREFETCH` mensagens sem confirmação por vez, e o serviço as trata uma a uma.
- Se a conexão cai, ou o RabbitMQ ainda não subiu, o serviço tenta de novo sozinho, esperando 1 s, 2 s, 4 s e assim por diante, até no máximo 30 s entre as tentativas.
- `GET /health` responde 200 (`{"status":"ok","rabbitmq":"connected"}`) só enquanto está conectado e consumindo a fila; sem isso, 503. A imagem final é `distroless`, sem shell nem `curl`: o health check do container é o próprio binário (`/notifications healthcheck`).

### Configuração

Tudo por variáveis de ambiente do container (no compose, entre parênteses, a variável do `.env` que as define):

| Variável | Padrão | O que é |
|---|---|---|
| `RABBITMQ_URL` | `amqp://rabbitmq:5672/` | URL AMQP do RabbitMQ, sem usuário e senha |
| `RABBITMQ_USER` / `RABBITMQ_PASSWORD` | `travel` / `travel` | Credenciais do RabbitMQ, à parte para senhas com `@`, `/`, `#` ou `%` funcionarem; a senha nunca vai para o log |
| `NOTIFICATIONS_QUEUE` | `notifications.travel-order-decisions` | Fila consumida |
| `NOTIFICATIONS_PREFETCH` | `10` | Mensagens entregues sem confirmação por vez |
| `HTTP_PORT` | `8080` | Porta do `/health` dentro do container (no host, `NOTIFICATIONS_PORT`, padrão 8089) |
| `LOG_LEVEL` (`NOTIFICATIONS_LOG_LEVEL`) | `info` | `debug`, `info`, `warn` ou `error` |

### Testes

`make go-test` roda os testes sem RabbitMQ no ar: o tratamento das mensagens (bytes de entrada; saem o `ack` ou a rejeição e a linha de log) e o contrato, que confere que o serviço aceita os exemplos válidos do JSON Schema em `contracts/events` e rejeita eventos que o próprio schema recusa. `make go-lint` roda o golangci-lint.

## Erros da API

Todo erro é devolvido no formato [RFC 9457 Problem Details](https://www.rfc-editor.org/rfc/rfc9457) (`application/problem+json`), com `title` e `detail` em português.

## Especificação OpenAPI e Insomnia

A API de Pedidos de Viagem está descrita em OpenAPI 3.0 em [`docs/openapi.yaml`](docs/openapi.yaml): todas as rotas de `/api/v1` e o `/health`, com os parâmetros, os corpos, as respostas, os erros e exemplos tirados de respostas reais da API. Ela traz dois servidores, produção (`https://travel-api.wizardtech.com.br`) e local (`http://localhost:8088`), e três esquemas de segurança: OAuth2 com o grant `password` no Keycloak de produção (`keycloak`) e no local (`keycloakLocal`), para o cliente pedir o token sozinho, e Bearer JWT, para um token obtido à parte.

O OpenAPI não deixa o endereço do token variar com o servidor, e o Insomnia, ao importá-lo, usa só o primeiro esquema OAuth2. Por isso há também a coleção pronta do Insomnia, [`docs/insomnia.yaml`](docs/insomnia.yaml), gerada da especificação, com um ambiente para cada lado:

| Ambiente | `base_url` | `token_url` |
|---|---|---|
| Produção | `https://travel-api.wizardtech.com.br` | `https://travel-auth.wizardtech.com.br/realms/travel-orders/protocol/openid-connect/token` |
| Local | `http://localhost:8088` | `http://localhost:8180/realms/travel-orders/protocol/openid-connect/token` |

### Importar no Insomnia

1. No Insomnia, clique em **Import** e escolha o arquivo `docs/insomnia.yaml` do repositório. Com o repositório público, dá para importar também pela URL `https://raw.githubusercontent.com/IgorSiqueira/travel-orders-service/main/docs/insomnia.yaml`.
2. Escolha o ambiente, **Produção** ou **Local**, no seletor de ambientes. Cada requisição pede o token sozinha, por OAuth2 (grant password), ao Keycloak do ambiente escolhido, e o manda como `Authorization: Bearer`.
3. Para agir como outra pessoa, edite o **Base Environment** e troque `username` e `password` (`administrador`, `solicitante1` ou `solicitante2`, com a senha igual ao usuário; o padrão é `solicitante1`).
4. As rotas de um pedido usam a variável `travel_order_id` do **Base Environment**: preencha com o `id` devolvido em **Criar Pedido de Viagem**. Na listagem, os filtros vêm desligados, com valores de exemplo; ligue os que quiser.

O Insomnia guarda o token em cada requisição. Depois de trocar de ambiente ou de usuário, limpe o token antigo na aba **Auth** da requisição (**Clear**), senão ela pode continuar mandando o anterior, e a API responde 401 (token de outro Keycloak) ou age como a pessoa anterior. O token vale 15 minutos em produção e 1 hora no local; vencido, a API responde 401 e basta pedir outro na mesma aba.

A pasta **Autenticação** tem a requisição **Obter token (Keycloak)**, que mostra a chamada por trás do token: um `POST` ao `token_url` do ambiente, com `grant_type=password`, `client_id`, `username` e `password` no corpo, em formulário. Ela é do Keycloak, não da API, e serve só de documentação: as outras requisições já pedem o token sozinhas. O `access_token` da resposta pode ir num cliente que não faça OAuth2, no cabeçalho `Authorization: Bearer <token>`.

Importar o `docs/openapi.yaml` direto também funciona, mas aí as requisições ficam com o endereço do token de produção, e no ambiente local é preciso trocá-lo à mão na aba **Auth**.

### Manter a especificação e a coleção

Ao mudar uma rota, uma validação ou o formato de uma resposta, atualize o `docs/openapi.yaml` na mesma mudança e regenere a coleção:

```bash
make insomnia
```

`make openapi-lint` roda o lint do [Redocly CLI](https://redocly.com/docs/cli/) num container, com as regras recomendadas e as exceções do [`redocly.yaml`](redocly.yaml). O CI roda o lint e recusa a coleção desatualizada em relação à especificação.

## CI

O GitHub Actions roda, em cada pull request e em cada push na `main`, quatro jobs: Pint, PHPStan, Deptrac e PHPUnit em Pedidos de Viagem; golangci-lint e `go test` nas Notificações; o lint da especificação OpenAPI com o Redocly CLI e a conferência de que a coleção do Insomnia está em dia com ela; e a validação do `docker-compose.prod.yml` com o build de todas as imagens de produção. Os testes do relay usam o MySQL e um publicador falso no lugar do RabbitMQ, e os das Notificações tratam as mensagens sem RabbitMQ; nenhum dos dois precisa do RabbitMQ no CI.
