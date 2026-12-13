<?php

/*
| Autenticação (ADR 0001): o serviço não tem usuários, senhas nem login. A única forma de
| autenticação é o token de acesso do Keycloak, validado pelo guard "keycloak"
| (App\Auth\KeycloakGuard, registrado no AppServiceProvider).
*/

return [

    'defaults' => [
        'guard' => 'api',
    ],

    'guards' => [
        'api' => [
            'driver' => 'keycloak',
        ],
    ],

];
