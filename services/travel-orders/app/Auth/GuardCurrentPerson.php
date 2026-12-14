<?php

namespace App\Auth;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Domain\Person;

/**
 * A pessoa autenticada pelo guard "api" (token de acesso) na requisição atual.
 */
final readonly class GuardCurrentPerson implements CurrentPerson
{
    public function __construct(private AuthFactory $auth) {}

    public function get(): Person
    {
        $user = $this->auth->guard('api')->user();

        return $user instanceof AuthenticatedUser ? $user->person : throw new AuthenticationException;
    }
}
