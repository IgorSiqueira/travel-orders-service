# HTTPS terminado no túnel da Cloudflare

Em produção, tudo chega pelo túnel da Cloudflare, que termina o HTTPS e repassa cada subdomínio `travel-*.wizardtech.com.br` em HTTP para o Traefik do Coolify. Por isso os domínios são cadastrados no Coolify com `http://` e o Coolify não emite certificados; o Keycloak roda com a URL pública `https://travel-auth.wizardtech.com.br` fixada e confiando nos cabeçalhos `X-Forwarded-*`, para que o `iss` dos tokens saia em HTTPS. Não troque os domínios do Coolify para `https://`: o desafio do Let's Encrypt não passa pelo túnel.

## Consequências

- Cada subdomínio novo precisa de uma rota própria no túnel da Cloudflare apontando para o Traefik, além do domínio no Coolify. Esse passo é manual e fica fora do repositório.
- Os subdomínios ficam em um só nível abaixo de `wizardtech.com.br`, porque o certificado gratuito da Cloudflare não cobre níveis mais profundos.

## Como ficou na implementação (issue #11)

O que a configuração de produção mostrou, sem mudar a decisão:

- O `iss` sai em HTTPS por causa da URL pública fixada no Keycloak (`KC_HOSTNAME=https://travel-auth.wizardtech.com.br`), não dos cabeçalhos: na configuração padrão, o Traefik do Coolify não confia nos `X-Forwarded-*` que chegam do túnel e os reescreve com o que ele mesmo recebeu, HTTP. O Keycloak continua com `KC_PROXY_HEADERS=xforwarded`, que dá a ele o IP de quem chamou e o host público.
- Pelo mesmo motivo, a API não descobre o esquema original pela requisição: em produção, os links que ela devolve (`Location` e paginação) partem de `APP_URL`.
- A documentação do Coolify sobre túneis cadastra os domínios com `https://` e o redirecionamento para HTTPS desligado. Mantivemos `http://`, que tem o mesmo efeito sem o Traefik tentar emitir certificado.
