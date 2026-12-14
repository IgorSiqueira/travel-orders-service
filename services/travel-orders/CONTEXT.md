# Pedidos de Viagem Corporativa

Gerencia os pedidos de viagem que os colaboradores fazem e a decisão de um administrador de aprová-los ou cancelá-los.

## Linguagem

### Pessoas

**Pessoa** (_Person_):
Quem está autenticado na API; conforme o papel, age como Solicitante ou Administrador.
_Evitar_: usuário, conta

**Solicitante** (_Requester_):
A pessoa autenticada que cria um Pedido de Viagem. O pedido guarda o nome e o e-mail dela como estavam no momento da criação, nunca um texto livre.
_Evitar_: viajante, cliente, usuário (quando se refere a quem pediu)

**Administrador** (_Administrator_):
A pessoa com permissão de ver os Pedidos de Viagem de todos os Solicitantes e tomar Decisões sobre eles. Também pode criar Pedidos de Viagem, e nesse caso é o Solicitante deles.
_Evitar_: aprovador, gestor, admin (na escrita de domínio)

### Pedido

**Pedido de Viagem** (_Travel Order_):
A solicitação de um Solicitante para viajar a um Destino a partir de uma Ida, com uma Volta opcional.
_Evitar_: ordem de viagem, requisição, reserva

**Destino** (_Destination_):
Uma cidade do Catálogo de Destinos. Nunca é texto digitado livremente.
_Evitar_: local, cidade de destino (como texto)

**Catálogo de Destinos** (_Destination Catalog_):
O conjunto fechado de cidades que podem ser Destino de um Pedido de Viagem.
_Evitar_: lista de cidades, base de localidades

**Ida** (_Departure_):
A data e hora de partida da viagem. Obrigatória e sempre no futuro no momento em que é informada.
_Evitar_: data de saída, início

**Volta** (_Return_):
A data e hora de retorno da viagem, sempre depois da Ida. Opcional: enquanto o pedido está Solicitado ela pode ser incluída ou removida; depois da Decisão, um pedido sem Volta é só de ida e o retorno vira outro Pedido de Viagem.
_Evitar_: data de chegada, fim

### Status e decisão

**Solicitado** (_Requested_):
O status de todo Pedido de Viagem recém-criado, ainda sem Decisão. É o único status em que o pedido pode ser editado ou receber uma Decisão.
_Evitar_: pendente, aberto, em análise

**Aprovado** (_Approved_):
Status final de um pedido que um Administrador autorizou. Um pedido Aprovado nunca é cancelado nem editado.
_Evitar_: autorizado, confirmado

**Cancelado** (_Cancelled_):
Status final de um pedido que um Administrador encerrou antes de aprová-lo.
_Evitar_: rejeitado, recusado, negado

**Decisão** (_Decision_):
O ato de um Administrador aprovar ou cancelar um pedido Solicitado. Ninguém toma Decisão sobre um pedido do qual é o Solicitante.
_Evitar_: avaliação, revisão, mudança de status (quando feita pelo Administrador)
