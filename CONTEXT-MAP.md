# Mapa de Contextos

## Contextos

- [Pedidos de Viagem](./services/travel-orders/CONTEXT.md): recebe os Pedidos de Viagem e registra as Decisões dos Administradores
- [Notificações](./services/notifications/CONTEXT.md): avisa o Solicitante sobre cada Decisão

## Relações

- **Pedidos de Viagem → Notificações**: Pedidos de Viagem publica `TravelOrderApproved` e `TravelOrderCancelled` no RabbitMQ (exchange `travel-orders`); Notificações consome e registra a Notificação (envio simulado). O evento carrega tudo o que a Notificação precisa, então Notificações não chama Pedidos de Viagem.
- **Keycloak (sistema externo) → Pedidos de Viagem**: o Keycloak é dono da identidade; Pedidos de Viagem só valida o token e conhece o Solicitante pelo `sub` e pelos dados copiados para o pedido.
