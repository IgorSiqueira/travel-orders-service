## Agent skills

### Issue tracker

Issues e specs ficam no GitHub Issues deste repositório, acessados pelo CLI `gh`. Veja `docs/agents/issue-tracker.md`.

### Labels de triagem

Usa os cinco labels padrão: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`. Veja `docs/agents/triage-labels.md`.

### Documentação de domínio

Multicontexto: o `CONTEXT-MAP.md` na raiz aponta para `services/<serviço>/CONTEXT.md`; ADRs do sistema em `docs/adr/` e de cada serviço em `services/<serviço>/docs/adr/`. Veja `docs/agents/domain.md`.

## Commits

- Toda mensagem de commit segue [Conventional Commits](https://www.conventionalcommits.org/): `<tipo>(<escopo opcional>): <descrição>`, com tipos como `feat`, `fix`, `docs`, `chore`, `refactor`, `test`, `ci`, `build`, `perf`, `style`.
- Descrição no imperativo, em minúsculas e sem ponto final. Mudança incompatível usa `!` após o tipo ou o rodapé `BREAKING CHANGE:`.
- Nunca adicionar `Co-Authored-By` nem qualquer outra assinatura ou atribuição de IA nos commits.
