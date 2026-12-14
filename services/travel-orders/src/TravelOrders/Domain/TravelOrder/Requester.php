<?php

namespace TravelOrders\Domain\TravelOrder;

use TravelOrders\Domain\Person;

/**
 * Cópia do Solicitante guardada no Pedido de Viagem, como ele era no momento da criação.
 */
final readonly class Requester
{
    /**
     * @param  string  $id  identificador da Pessoa no Keycloak (claim `sub`)
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
    ) {}

    public static function fromPerson(Person $person): self
    {
        return new self($person->id, $person->name, $person->email);
    }
}
