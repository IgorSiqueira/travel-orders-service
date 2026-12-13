## Agent skills

### Issue tracker

Issues e specs ficam no GitHub Issues deste repositório, acessados via `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

Usa os cinco labels padrão: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: um `CONTEXT.md` e `docs/adr/` na raiz do repo. See `docs/agents/domain.md`.

## Commits

- Toda mensagem de commit segue [Conventional Commits](https://www.conventionalcommits.org/): `<tipo>(<escopo opcional>): <descrição>`, com tipos como `feat`, `fix`, `docs`, `chore`, `refactor`, `test`, `ci`, `build`, `perf`, `style`.
- Descrição no imperativo, em minúsculas e sem ponto final. Mudança incompatível usa `!` após o tipo ou o rodapé `BREAKING CHANGE:`.
- Nunca adicionar `Co-Authored-By` nem qualquer outra assinatura ou atribuição de IA nos commits.
