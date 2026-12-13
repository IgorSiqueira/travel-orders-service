# Serviço de Notificações em Go

O serviço de Notificações é escrito em Go (1.27, `amqp091-go`), enquanto Pedidos de Viagem é Laravel. Escolhemos Go de propósito: para provar que os serviços só conversam pelo contrato do evento, independentemente da linguagem; porque um consumidor de fila é um processo longo e leve, e Go dá um binário pequeno, pouca memória e concorrência nativa; e para demonstrar o domínio do projeto em mais de uma linguagem. Não reescreva em PHP "para padronizar".

## Consequências

- O contrato do evento (ver ADR-0002) é a única coisa compartilhada; não há código comum entre os serviços.
- O CI tem duas pipelines: PHP (Pint, PHPStan, Deptrac, PHPUnit) e Go (golangci-lint, go test).
