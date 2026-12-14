<?php

/*
| Autenticação (ADR 0001): o serviço não tem usuários, senhas nem login. A única forma de
| autenticação é o token de acesso do Keycloak, lido pelo driver "access-token"
| (App\Auth\AccessTokenGuard, registrado no IdentityServiceProvider).
*/

return [

    'defaults' => [
        'guard' => 'api',
    ],

    'guards' => [
        'api' => [
            'driver' => 'access-token',
        ],
    ],

];
