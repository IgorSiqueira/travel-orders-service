# HTTPS terminado no túnel da Cloudflare

Em produção, tudo chega pelo túnel da Cloudflare, que termina o HTTPS e repassa cada subdomínio `travel-*.wizardtech.com.br` em HTTP para o Traefik do Coolify. Por isso os domínios são cadastrados no Coolify com `http://` e o Coolify não emite certificados; o Keycloak roda com a URL pública `https://travel-auth.wizardtech.com.br` fixada e confiando nos cabeçalhos `X-Forwarded-*`, para que o `iss` dos tokens saia em HTTPS. Não troque os domínios do Coolify para `https://`: o desafio do Let's Encrypt não passa pelo túnel.

## Consequências

- Cada subdomínio novo precisa de uma rota própria no túnel da Cloudflare apontando para o Traefik, além do domínio no Coolify. Esse passo é manual e fica fora do repositório.
- Os subdomínios ficam em um só nível abaixo de `wizardtech.com.br`, porque o certificado gratuito da Cloudflare não cobre níveis mais profundos.
