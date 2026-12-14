# Identidade delegada ao Keycloak

O serviço de Pedidos de Viagem não tem tabela de usuários nem endpoint de login: ele só valida o JWT RS256 emitido pelo Keycloak, usando as chaves públicas (JWKS) em cache, e reconhece o Administrador pelo papel `travel-admin` do realm. Escolhemos isso em vez de emitir JWT próprio para que a identidade tenha um dono fora do serviço, como num ecossistema de microsserviços. O Keycloak usa seu próprio PostgreSQL; o serviço continua no MySQL.

## Consequências

- O Solicitante é identificado pelo `sub` do token, e o pedido guarda uma cópia do nome e do e-mail do momento da criação. Não consultamos o Keycloak depois disso.
- No ambiente local o realm sobe por arquivo de importação com usuários de teste; nos testes automatizados os tokens são assinados com um par de chaves local, sem Keycloak.
- Em produção (issue #11) o mesmo arquivo do realm vai dentro da imagem do Keycloak, com os mesmos usuários de teste, porque a demonstração pública usa essas pessoas; as senhas vêm de variáveis de ambiente com padrão público (a mesma do nome de usuário), publicado no README, porque a demonstração é aberta.
