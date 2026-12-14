# Deploy em produção (Coolify + túnel da Cloudflare)

Roteiro para colocar a demonstração no ar no servidor Coolify v4, atrás do túnel da Cloudflare. O repositório já traz tudo o que roda lá: o [`docker-compose.prod.yml`](../docker-compose.prod.yml) e as imagens que ele constrói. Os passos manuais (cadastro no Coolify e rotas no túnel) estão no fim, nas seções [Coolify](#passos-no-coolify) e [Cloudflare](#passos-no-túnel-da-cloudflare).

## Como o tráfego chega

```
navegador / curl ──HTTPS──▶ Cloudflare ──túnel──▶ cloudflared ──HTTP──▶ Traefik do Coolify ──HTTP──▶ container
```

O HTTPS termina na Cloudflare ([ADR 0005](adr/0005-https-terminado-no-tunel-cloudflare.md)). O túnel entrega tudo em HTTP ao Traefik do Coolify, que escolhe o container pelo domínio. Por isso os domínios são cadastrados no Coolify com `http://`, e nenhum serviço publica porta no host.

| Subdomínio | Serviço do compose | Porta no container | O que é |
|---|---|---|---|
| `travel-api.wizardtech.com.br` | `travel-orders-web` | 80 | API de Pedidos de Viagem (`/api/v1`) e `/health` |
| `travel-auth.wizardtech.com.br` | `keycloak` | 8080 | Keycloak: tokens, realm `travel-orders` e console de administração |
| `travel-rabbitmq.wizardtech.com.br` | `rabbitmq` | 15672 | Painel de gerenciamento do RabbitMQ |
| `travel-notifications.wizardtech.com.br` | `notifications` | 8080 | `GET /health` das Notificações |
| `travel-logs.wizardtech.com.br` | `dozzle` | 8080 | Dozzle, visor dos logs de todos os containers do compose, com login |

Ficam só na rede interna do compose: `travel-orders-app` (php-fpm), `travel-orders-relay`, `mysql`, `keycloak-db` e a porta AMQP (5672) do RabbitMQ.

## O que o compose de produção faz

- **Sem nada montado do host.** Depois do build, o servidor só tem o compose e as variáveis, não os arquivos do repositório. Por isso o código da API, o realm do Keycloak, as definições do RabbitMQ e a configuração do nginx vão dentro das imagens:
  - `services/travel-orders/Dockerfile`, etapa `prod`: PHP 8.4-FPM com o código, dependências do Composer sem pacotes de desenvolvimento (`--no-dev`, autoload otimizado) e opcache sem revalidar arquivos. Também é a imagem do relay do outbox.
  - Mesmo Dockerfile, etapa `web`: nginx com os arquivos públicos.
  - `docker/keycloak/Dockerfile`: Keycloak 26 já com o build de produção (`kc.sh build`, PostgreSQL e health check) e o realm. Sobe com `start --optimized --import-realm`.
  - `docker/rabbitmq/Dockerfile`: a mesma imagem do desenvolvimento, RabbitMQ 4.3 com o plugin de deduplicação e a topologia.
  - `docker/dozzle/Dockerfile`: Dozzle (licença MIT) com o login gerado a partir das variáveis de ambiente.
  - `services/notifications/Dockerfile`: a mesma imagem distroless do desenvolvimento.
- **Na subida da API** (`entrypoint-prod`): gera os caches de configuração e de rotas a partir das variáveis de ambiente, roda as migrations e o seed do Catálogo de Destinos (idempotente) e só então inicia o php-fpm.
- **Ordem de subida:** a API espera o MySQL e o Keycloak ficarem saudáveis; o relay espera o MySQL, a API (que roda as migrations) e o RabbitMQ; as Notificações esperam o RabbitMQ; o Keycloak espera o PostgreSQL; o nginx espera a API. Todos os serviços têm health check.
- **Keycloak em modo de produção**, com a URL pública fixada (`KC_HOSTNAME=https://travel-auth.wizardtech.com.br`), HTTP habilitado atrás do proxy (`KC_HTTP_ENABLED=true`) e confiando nos cabeçalhos `X-Forwarded-*` (`KC_PROXY_HEADERS=xforwarded`). Todo token sai com esse `iss`, peça-se o token pelo túnel ou pela rede interna. A API valida o `iss` contra a mesma URL e busca as chaves públicas (JWKS) por `http://keycloak:8080`, sem sair do servidor ([ADR 0001](adr/0001-identidade-delegada-ao-keycloak.md)).
- **Um usuário do RabbitMQ por papel:** o administrador (`admin`) entra no painel; o relay usa `travel-orders-relay`, que só publica na exchange `travel-orders`; as Notificações usam `notifications`, que só consome a fila `notifications.travel-order-decisions`.
- **Links da API com a URL pública:** em produção, o `Location` de um pedido criado e os links de paginação partem de `APP_URL` (`https://travel-api.wizardtech.com.br`), porque a API recebe HTTP e o Traefik do Coolify não repassa o esquema original.
- **Dozzle** mostra só os containers com o rótulo `travel-orders.logs=true` (todos os deste compose, menos ele mesmo), não os demais do servidor. Ações sobre containers e shell ficam desligados.

## Variáveis de ambiente

### Senhas públicas da demonstração

A demonstração é pública: as senhas que as pessoas digitam têm padrão fixo no compose e estão no [README](../README.md#demonstração-online). Para trocar alguma, defina a variável em **Environment Variables** e faça um novo deploy, lembrando quando a troca vale.

| Variável | Padrão | Para quê | Quando uma troca vale |
|---|---|---|---|
| `TRAVEL_ADMIN_PASSWORD` | `administrador` | Senha de `administrador` (Ana Lima, Administradora) no realm | Só na primeira importação do realm; depois, pelo console |
| `TRAVEL_REQUESTER1_PASSWORD` | `solicitante1` | Senha de `solicitante1` (Bruno Costa) | Idem |
| `TRAVEL_REQUESTER2_PASSWORD` | `solicitante2` | Senha de `solicitante2` (Carla Dias) | Idem |
| `KEYCLOAK_ADMIN_PASSWORD` | `admin` | Senha do administrador do console do Keycloak (usuário `KEYCLOAK_ADMIN_USERNAME`) | Só na primeira subida; depois, pelo próprio console |
| `RABBITMQ_ADMIN_PASSWORD` | `admin` | Senha do administrador do RabbitMQ (painel) | Na próxima subida do RabbitMQ |
| `DOZZLE_PASSWORD` | `admin` | Senha do login do Dozzle | Na próxima subida do Dozzle |

Com essas senhas, qualquer pessoa pode mudar o realm (inclusive a senha dos usuários, pelo console de conta ou pelo de administração), as filas e os usuários do RabbitMQ. Se alguém estragar a demonstração, veja [Restaurar a demonstração](#restaurar-a-demonstração).

### Segredos: gerados pelo Coolify

As senhas que ninguém digita ficam fora do repositório. O compose cita esses segredos como variáveis mágicas do Coolify, `${SERVICE_PASSWORD_<NOME>}`: no primeiro deploy, o Coolify gera cada uma (32 letras e números), guarda nas variáveis de ambiente do recurso e reaproveita o mesmo valor em todo serviço que a cita e nos deploys seguintes. Não é preciso cadastrar nada; para saber uma senha, abra **Environment Variables** do recurso.

| Variável | Para quê | Quando uma troca vale |
|---|---|---|
| `SERVICE_PASSWORD_APPKEY` | `APP_KEY` da API (chave de criptografia do Laravel) | No próximo deploy |
| `SERVICE_PASSWORD_MYSQL` | Senha do usuário `travel_orders` do MySQL, usada pela API e pelo relay | Só na criação do volume do MySQL (veja abaixo) |
| `SERVICE_PASSWORD_MYSQLROOT` | Senha do `root` do MySQL (nenhum serviço usa) | Só na criação do volume do MySQL |
| `SERVICE_PASSWORD_KEYCLOAKDB` | Senha do PostgreSQL do Keycloak | Só na criação do volume do PostgreSQL |
| `SERVICE_PASSWORD_RABBITMQRELAY` | Senha do usuário do relay no RabbitMQ | Na próxima subida do RabbitMQ e do relay |
| `SERVICE_PASSWORD_RABBITMQNOTIFICATIONS` | Senha do usuário das Notificações no RabbitMQ | Na próxima subida do RabbitMQ e das Notificações |

Para definir um valor próprio em vez do gerado, edite a variável em **Environment Variables** e faça um novo deploy. Gere senhas só com letras e números (o realm do Keycloak recebe as senhas dentro de um JSON), por exemplo com:

```bash
openssl rand -hex 16
```

O `SERVICE_PASSWORD_APPKEY` precisa ter exatamente 32 caracteres (o `openssl rand -hex 16` acima serve) ou ser `base64:` seguido de 32 bytes em base64 (`echo "base64:$(openssl rand -base64 32)"`).

As senhas do MySQL e do PostgreSQL ficam gravadas nos volumes na primeira subida, e as do realm e do console do Keycloak, no banco do Keycloak. Trocar essas variáveis depois não muda a senha guardada; os serviços passariam a usar uma senha que o banco não aceita. Para trocar, mude primeiro no próprio banco (ou no console do Keycloak) e depois a variável, ou apague o volume, perdendo os dados.

### Configuração: valores padrão que não são segredo

| Variável | Padrão | O que é |
|---|---|---|
| `KEYCLOAK_PUBLIC_URL` | `https://travel-auth.wizardtech.com.br` | URL pública do Keycloak: o hostname dele e o `iss` que a API aceita |
| `API_PUBLIC_URL` | `https://travel-api.wizardtech.com.br` | URL pública da API (`APP_URL`), base do `Location` e dos links de paginação |
| `TRAVEL_ACCESS_TOKEN_LIFESPAN` | `900` | Duração do token de acesso, em segundos (15 minutos). Vale só na primeira importação do realm; depois, mude no console (Realm settings > Sessions/Tokens) |
| `KEYCLOAK_ADMIN_USERNAME` | `admin` | Usuário do console do Keycloak |
| `RABBITMQ_USER` | `admin` | Administrador do RabbitMQ (painel) |
| `RABBITMQ_PUBLISHER_USER` | `travel-orders-relay` | Usuário do relay no RabbitMQ (só publica) |
| `RABBITMQ_CONSUMER_USER` | `notifications` | Usuário das Notificações no RabbitMQ (só consome) |
| `DOZZLE_USERNAME` | `admin` | Usuário do login do Dozzle |
| `API_LOG_LEVEL` | `info` | Nível de log da API e do relay |
| `NOTIFICATIONS_LOG_LEVEL` | `info` | Nível de log das Notificações (`debug`, `info`, `warn`, `error`) |

Os nomes de usuário do RabbitMQ aceitam letras, números, ponto, hífen e sublinhado. Um usuário renomeado continua no RabbitMQ com o nome antigo até ser apagado pelo painel, porque a importação das definições acrescenta e atualiza, mas não remove.

### Duração do token de acesso

Em produção o token de acesso vale **15 minutos**; no desenvolvimento continua em 1 hora (o mesmo arquivo do realm lê `TRAVEL_ACCESS_TOKEN_LIFESPAN`, com padrão 3600). A API valida o token sozinha, pela assinatura, sem consultar o Keycloak, então um token vazado não pode ser revogado e vale até expirar: quanto mais curto, menor a janela. O padrão do Keycloak é 5 minutos, mas a demonstração é feita com `curl`, pedindo token por usuário e senha, e 5 minutos atrapalham quem percorre o fluxo inteiro. Quando expira, a API responde 401 e basta pedir outro token.

## Passos no Coolify

1. **Criar o recurso.** No projeto e ambiente desejados, **+ New**:
   - com o GitHub App do Coolify instalado no repositório: **Private Repository (with GitHub App)**, escolher o app e **Load Repository**;
   - sem o app (repositório público): **Public Repository**, com a URL `https://github.com/IgorSiqueira/travel-orders-service`.
2. **Branch e build:** branch `main`; **Build Pack** = **Docker Compose**; **Base Directory** = `/`; **Docker Compose Location** = `/docker-compose.prod.yml`. Carregue o compose: o Coolify lista os serviços e cria as variáveis `SERVICE_PASSWORD_*` e as de configuração em **Environment Variables**.
3. **Domínios**, em cada serviço, sempre com `http://` ([ADR 0005](adr/0005-https-terminado-no-tunel-cloudflare.md)) e com a porta do container:

   | Serviço | Domínio |
   |---|---|
   | `travel-orders-web` | `http://travel-api.wizardtech.com.br` |
   | `keycloak` | `http://travel-auth.wizardtech.com.br:8080` |
   | `rabbitmq` | `http://travel-rabbitmq.wizardtech.com.br:15672` |
   | `notifications` | `http://travel-notifications.wizardtech.com.br:8080` |
   | `dozzle` | `http://travel-logs.wizardtech.com.br:8080` |

   Na versão 4.7 do Coolify isso fica em **Domains > Add Domain**, com campos separados: **Service**, **Protocol** = `http`, **Domain** sem protocolo e **Port** com a porta do container. Dois detalhes dessa tela:
   - o aviso **Unrecognized internal port** aparece porque o compose não declara `expose`; as portas da tabela são as que cada container escuta, então confirme com **Use This Port Anyway**;
   - o Coolify cria sozinho uma cópia `www.` de cada domínio (por exemplo `www.travel-api.wizardtech.com.br`). Remova cada uma em **Domain actions > Delete**, desmarcando **Also delete the DNS record**: o certificado da Cloudflare cobre só um nível de subdomínio, e a rota curinga do túnel não precisa de registro novo.

   Os demais serviços ficam sem domínio. A porta depois do domínio é a do container, não a pública: quem acessa usa `https://` e a porta padrão. Não troque para `https://`: o Traefik tentaria emitir certificado pelo Let's Encrypt, e o desafio não passa pelo túnel. (A documentação do Coolify sobre túneis sugere `https://` com o redirecionamento para HTTPS desligado; com `http://` o efeito é o mesmo, sem a tentativa de certificado.)
4. **Deploy a cada push na `main`:** em **Advanced > Deployment**, **Auto deploy** = **Deploy on push (webhooks)** (já vem assim).
   - Com o GitHub App, não há mais nada a fazer: o app recebe os eventos do GitHub.
   - Sem o app: em **Webhooks**, preencha um **Webhook secret** longo e salve; copie a URL **GitHub** em **Manual Git webhooks**. No GitHub, **Settings > Webhooks > Add webhook**: **Payload URL** = a URL copiada, **Content type** = `application/json`, **Secret** = o mesmo valor, evento **Just the push event**.
5. **Build arguments:** em **Advanced > Build & deploy**, **Build arguments** = **Managed manually in Dockerfile**. No padrão (**Inject build args automatically**) o Coolify acrescenta aos Dockerfiles um `ARG` para cada variável de ambiente, senhas incluídas, e elas podem ficar no histórico das imagens (`docker history`). Nenhuma imagem deste repositório precisa de build arg.
6. **Deploy.** O primeiro leva alguns minutos (build das imagens; o Keycloak sozinho leva perto de um minuto para ficar saudável). Acompanhe em **Deployment Logs** e confira que todos os serviços ficam `healthy`.
7. **Senhas:** as que as pessoas usam são as públicas da demonstração (veja [Senhas públicas da demonstração](#senhas-públicas-da-demonstração)); as geradas ficam em **Environment Variables** e ninguém precisa delas no dia a dia.

## Passos no túnel da Cloudflare

Primeiro confira se já não está pronto. No túnel do servidor (`ServidorPessoal`), aba **Rotas**, existe uma rota curinga `*.wizardtech.com.br` → `http://localhost:80` (o Traefik do Coolify), e o DNS da zona tem o registro curinga apontando para o túnel. Com os dois, os cinco subdomínios já chegam ao Traefik e não há nada a criar. Para conferir, antes do deploy `curl -s -o /dev/null -w '%{http_code}' https://travel-api.wizardtech.com.br/` responde um erro do Traefik (404 ou 503), e não um erro de DNS ou da Cloudflare (530 ou 1033).

Sem a rota curinga, no painel **Zero Trust > Networks > Tunnels**, no túnel que leva ao servidor do Coolify, aba **Rotas** (ou **Public Hostname**), acrescente uma rota por subdomínio, todas para o Traefik do Coolify, antes de qualquer rota mais genérica (a primeira que casa é a que vale):

| Subdomínio | Domínio | Serviço |
|---|---|---|
| `travel-api` | `wizardtech.com.br` | o mesmo destino HTTP das rotas que já levam ao Traefik do Coolify (`http://localhost:80`, com o `cloudflared` na rede do host) |
| `travel-auth` | `wizardtech.com.br` | idem |
| `travel-rabbitmq` | `wizardtech.com.br` | idem |
| `travel-notifications` | `wizardtech.com.br` | idem |
| `travel-logs` | `wizardtech.com.br` | idem |

O tipo do serviço é **HTTP**, nunca HTTPS: o Traefik recebe em HTTP na porta 80. Se a Cloudflare recusar criar o DNS de um subdomínio porque já existe um registro com esse nome, apague o registro antigo ou troque-o por um CNAME para `<id-do-túnel>.cfargotunnel.com`, com proxy ligado. Os subdomínios ficam num só nível abaixo de `wizardtech.com.br`, porque o certificado gratuito da Cloudflare não cobre níveis mais profundos.

## Conferir depois do deploy

```bash
# Health da API e das Notificações (públicos)
curl -s https://travel-api.wizardtech.com.br/health
curl -s https://travel-notifications.wizardtech.com.br/health

# Sem token, 401
curl -s -o /dev/null -w '%{http_code}\n' https://travel-api.wizardtech.com.br/api/v1/travel-orders

# Token de um Solicitante e do Administrador (senhas públicas da demonstração)
token() {
  curl -s https://travel-auth.wizardtech.com.br/realms/travel-orders/protocol/openid-connect/token \
    -d grant_type=password -d client_id=travel-orders-api -d username="$1" --data-urlencode password="$2" \
    | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p'
}
SOLICITANTE=$(token solicitante1 solicitante1)
ADMIN=$(token administrador administrador)

# Criar um pedido e aprovar
ID=$(curl -s -X POST https://travel-api.wizardtech.com.br/api/v1/travel-orders \
  -H "Authorization: Bearer $SOLICITANTE" -H 'Content-Type: application/json' \
  -d '{"destination_id":3550308,"departure_at":"2027-03-15T09:30:00-03:00","return_at":"2027-03-20T18:00:00-03:00"}' \
  | grep -o '"id":"[^"]*"' | head -1 | cut -d'"' -f4)
curl -s -X POST https://travel-api.wizardtech.com.br/api/v1/travel-orders/$ID/approve -H "Authorization: Bearer $ADMIN"
```

Depois da aprovação, a Notificação aparece em https://travel-logs.wizardtech.com.br, no container `notifications`, com a mensagem `Notificação registrada (envio simulado)`. O `iss` do token tem de ser `https://travel-auth.wizardtech.com.br`; se a API recusar um token, o motivo aparece no log de `travel-orders-app`.

## Testar o compose de produção na própria máquina

Dá para subir o compose de produção localmente, com valores falsos para os segredos e um arquivo de override (não versionado) que publica as portas. Num diretório fora do repositório, crie `prod.env` com uma linha `SERVICE_PASSWORD_<NOME>=<valor>` para cada segredo da tabela (letras e números; `SERVICE_PASSWORD_APPKEY` com 32 caracteres) e `override.yml`:

```yaml
services:
  travel-orders-web: { ports: ["18088:80"] }
  keycloak: { ports: ["18180:8080"] }
  rabbitmq: { ports: ["18672:15672"] }
  notifications: { ports: ["18089:8080"] }
  dozzle: { ports: ["18090:8080"] }
```

```bash
docker compose -p travel-orders-prod -f docker-compose.prod.yml -f <dir>/override.yml --env-file <dir>/prod.env up -d --build
```

O Keycloak continua emitindo tokens com o `iss` `https://travel-auth.wizardtech.com.br`, mesmo pedidos por `http://localhost:18180`, e a API aceita esses tokens: é o mesmo caminho de produção. Para derrubar e apagar os dados: o mesmo comando com `down -v` no lugar de `up -d --build`.

## Pontos de atenção

- **Tudo público:** `travel-auth` publica o Keycloak inteiro, inclusive `/admin`, e a senha do administrador está no README, assim como a do painel do RabbitMQ e a do Dozzle. É uma escolha da demonstração; num ambiente real, o `/admin` e o painel ficariam fora do túnel, e as senhas seriam segredo. O Dozzle, mesmo com a senha pública, só lê logs: sem `DOZZLE_ENABLE_ACTIONS` nem `DOZZLE_ENABLE_SHELL`, não para nem reinicia containers e não abre terminal, e o filtro mostra só os containers deste compose.
- **Cabeçalhos do proxy:** o Traefik do Coolify, na configuração padrão, não confia nos `X-Forwarded-*` que recebe do túnel e os reescreve com o que ele mesmo vê (HTTP). Nada aqui depende do esquema original: o Keycloak tem a URL pública fixada e a API usa `APP_URL` nos links.
- **Filtro do Dozzle:** se o Dozzle não mostrar nenhum container, confira em `docker inspect` se os containers ficaram com o rótulo `travel-orders.logs=true`; sem ele, troque o `DOZZLE_FILTER` por um rótulo que o Coolify põe nos containers do recurso (`coolify.applicationId=<id>`).
- **Dados:** os volumes `mysql-data`, `keycloak-db-data` e `rabbitmq-data` guardam os pedidos, o realm e as mensagens. Apagar o recurso no Coolify com os volumes apaga tudo.

## Restaurar a demonstração

Com as senhas de administrador públicas, alguém pode mudar o realm, as filas ou os usuários. Para voltar ao estado do repositório:

- **Keycloak (realm e usuários):** no Coolify, pare o recurso, apague o volume `keycloak-db-data` em **Persistent Storage** e faça um novo deploy. O realm é importado de novo, com as senhas públicas, e o administrador do console é recriado. Os Pedidos de Viagem no MySQL continuam, mas os ids dos usuários mudam, então os pedidos antigos deixam de aparecer para quem os criou (o Administrador continua vendo todos).
- **RabbitMQ:** um novo deploy reaplica os usuários, as permissões, a exchange e as filas do arquivo de definições. O que alguém tiver criado a mais continua lá até ser apagado pelo painel; para zerar, apague o volume `rabbitmq-data`, perdendo as mensagens que ainda não foram consumidas.
