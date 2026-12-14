<?php

namespace TravelOrders\Application\Identity;

use TravelOrders\Domain\Person;

/**
 * A pessoa autenticada na requisição atual.
 *
 * É por aqui que controllers e casos de uso sabem quem é o Solicitante ou o Administrador,
 * sem depender de como a autenticação é feita.
 */
interface CurrentPerson
{
    /**
     * Só deve ser chamado em rotas autenticadas; fora delas a requisição é recusada como não autenticada.
     */
    public function get(): Person;
}
