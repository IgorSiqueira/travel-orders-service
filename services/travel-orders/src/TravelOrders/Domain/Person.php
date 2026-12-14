<?php

namespace TravelOrders\Domain;

/**
 * A pessoa autenticada pelo Keycloak que está usando a API.
 *
 * É Solicitante dos Pedidos de Viagem que cria e, se tiver o papel de Administrador,
 * pode ver os pedidos de todos e tomar Decisões sobre os pedidos alheios.
 */
final readonly class Person
{
    /**
     * @param  string  $id  identificador estável da pessoa no Keycloak (claim `sub`)
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public bool $isAdministrator,
    ) {}
}
