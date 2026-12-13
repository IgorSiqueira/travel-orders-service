<?php

/*
| Identidade delegada ao Keycloak (ADR 0001). O serviço só valida o token de acesso.
|
| A URL pública é a que as pessoas usam para pedir o token e, por isso, a que sai no
| `iss` dele; a URL interna é por onde a API busca as chaves públicas (JWKS) dentro
| da rede do compose. Em produção a pública é https://travel-auth.wizardtech.com.br (ADR 0005).
*/

return [
    'public_url' => env('KEYCLOAK_PUBLIC_URL', 'http://localhost:8180'),
    'internal_url' => env('KEYCLOAK_INTERNAL_URL', 'http://keycloak:8080'),
    'realm' => env('KEYCLOAK_REALM', 'travel-orders'),

    // Client do Keycloak que precisa constar na audiência (`aud`) do token.
    'audience' => env('KEYCLOAK_AUDIENCE', 'travel-orders-api'),

    // Papel de realm que faz da pessoa um Administrador.
    'administrator_role' => 'travel-admin',

    // Por quanto tempo (segundos) as chaves públicas do realm ficam em cache.
    'jwks_cache_ttl' => (int) env('KEYCLOAK_JWKS_CACHE_TTL', 3600),
];
