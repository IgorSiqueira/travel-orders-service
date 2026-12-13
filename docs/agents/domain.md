# Documentação de domínio

Como as skills de engenharia devem consumir a documentação de domínio deste repositório ao explorar o código.

## Antes de explorar, leia

- **`CONTEXT-MAP.md`** na raiz: ele aponta para um `CONTEXT.md` por serviço. Leia cada um que tiver relação com o assunto.
- **`docs/adr/`**: leia os ADRs que tocam a área em que você vai trabalhar. Confira também `services/<serviço>/docs/adr/`, onde ficam as decisões de um serviço só.

Se algum desses arquivos não existir, **siga em frente sem comentar**. Não aponte a ausência nem sugira criá-los antecipadamente. A skill `/domain-modeling` (acionada pelo `/grill-with-docs` e pelo `/improve-codebase-architecture`) os cria quando um termo ou decisão for de fato definido.

## Estrutura de arquivos

Este repositório é **multicontexto** (há um `CONTEXT-MAP.md` na raiz):

```
/
├── CONTEXT-MAP.md
├── docs/adr/                          ← decisões do sistema todo
└── services/
    ├── travel-orders/
    │   ├── CONTEXT.md
    │   └── docs/adr/                  ← decisões só deste serviço
    └── notifications/
        ├── CONTEXT.md
        └── docs/adr/
```

## Use o vocabulário do glossário

Quando o que você escrever citar um conceito de domínio (título de issue, proposta de refatoração, hipótese, nome de teste), use o termo como definido no `CONTEXT.md`. Não troque por sinônimos que o glossário manda evitar.

Se o conceito de que você precisa ainda não está no glossário, isso é um sinal: ou você está inventando um termo que o projeto não usa (reconsidere), ou existe uma lacuna real (anote para o `/domain-modeling`).

## Aponte conflitos com ADRs

Se o que você produzir contradizer um ADR existente, diga isso explicitamente em vez de passar por cima em silêncio:

> _Contradiz o ADR-0002 (notificação por eventos com outbox), mas vale reabrir porque…_
