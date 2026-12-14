<?php

namespace TravelOrders\Domain\TravelOrder;

use TravelOrders\Domain\Person;

/**
 * O Administrador que toma uma Decisão, como ele era no momento em que decidiu.
 */
final readonly class Administrator
{
    /**
     * @param  string  $id  identificador da Pessoa no Keycloak (claim `sub`)
     */
    private function __construct(
        public string $id,
        public string $name,
    ) {}

    /**
     * Só a partir de uma Pessoa com o papel de Administrador: é aqui que fica a regra de que só o
     * Administrador toma Decisões.
     *
     * @throws OnlyAnAdministratorDecides quando a Pessoa não tem o papel de Administrador
     */
    public static function fromPerson(Person $person): self
    {
        if (! $person->isAdministrator) {
            throw new OnlyAnAdministratorDecides;
        }

        return new self($person->id, $person->name);
    }

    /**
     * Remonta quem decidiu uma Decisão já guardada, sem reaplicar a regra (o papel pode ter mudado depois).
     */
    public static function reconstitute(string $id, string $name): self
    {
        return new self($id, $name);
    }
}
