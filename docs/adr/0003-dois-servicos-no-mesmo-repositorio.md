# Dois serviços no mesmo repositório

Pedidos de Viagem (`services/travel-orders`) e Notificações (`services/notifications`) são aplicações separadas, com bancos e deploys independentes, mas vivem no mesmo repositório e sobem juntas por um único `docker compose`. Escolhemos isso em vez de um repositório por serviço porque é um projeto de uma pessoa e o contrato de eventos entre os dois muda junto; os serviços nunca importam código um do outro.
