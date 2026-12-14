# Contratos entre os serviços

Contratos dos eventos que Pedidos de Viagem publica e Notificações consome, em [JSON Schema](https://json-schema.org/) (draft 2020-12). Cada serviço usa estes arquivos nos próprios testes; não há código compartilhado entre eles.

| Arquivo | Eventos | Routing keys (exchange `travel-orders`) |
| --- | --- | --- |
| [`events/travel-order-decision.v1.schema.json`](events/travel-order-decision.v1.schema.json) | `TravelOrderApproved`, `TravelOrderCancelled` | `travel_order.approved`, `travel_order.cancelled` |

- O envelope traz `event_id`, `event_type`, `schema_version`, `occurred_at` e, em `data`, o pedido, o Solicitante e a Decisão: tudo o que a Notificação precisa.
- O `event_id` é também o `message_id` e a chave de deduplicação na publicação.
- O schema traz exemplos válidos em `examples`; o teste de contrato de Pedidos de Viagem verifica que eles seguem o schema.
- Mudança no formato do evento é nova versão: um novo arquivo `*.v2.schema.json` e `schema_version` 2, mantendo o anterior enquanto houver consumidor dele.
