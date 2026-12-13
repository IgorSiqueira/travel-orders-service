# DDD com domínio sem Eloquent

As regras de Pedido de Viagem vivem em `src/TravelOrders/`, em três camadas: `Domain` (agregado `TravelOrder`, objetos de valor, eventos de domínio e interface do repositório, sem nenhuma dependência do Laravel), `Application` (um caso de uso por operação) e `Infrastructure` (models Eloquent só como persistência, mapeados para o agregado, além de outbox, RabbitMQ e Keycloak). `app/Http` apenas traduz HTTP em casos de uso. Escolhemos isso em vez do Laravel convencional com Eloquent no centro para que as regras de transição, propriedade e Decisão fiquem num só lugar e sejam testadas sem banco.

## Consequências

- Leituras (listagem e consulta por ID) não passam pelo agregado: usam uma consulta de leitura dedicada que devolve o formato da API (CQRS-lite). Só os comandos passam pelo agregado e pelo repositório.
- Existe mapeamento explícito entre o model Eloquent e o agregado; não "simplifique" usando o model Eloquent como entidade de domínio.
- Preocupações que não são regra de Pedido de Viagem, como o health check e o formato dos erros HTTP, ficam em `app/` e podem usar o Laravel diretamente, sem passar por caso de uso.
