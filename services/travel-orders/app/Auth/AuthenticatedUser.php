<?php

namespace App\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use LogicException;
use TravelOrders\Domain\Person;

/**
 * A pessoa autenticada pelo token de acesso, no formato que o sistema de autenticação do Laravel espera.
 *
 * Só adapta {@see Person}, que fica no domínio e não pode depender do Laravel. Não há senha
 * nem "lembrar de mim": a identidade vem inteira do token de acesso.
 */
final readonly class AuthenticatedUser implements Authenticatable
{
    private const NO_PASSWORD = 'Pessoas autenticadas por token de acesso não têm senha no serviço.';

    public function __construct(public Person $person) {}

    public function getAuthIdentifierName(): string
    {
        return 'sub';
    }

    public function getAuthIdentifier(): string
    {
        return $this->person->id;
    }

    public function getAuthPasswordName(): string
    {
        throw new LogicException(self::NO_PASSWORD);
    }

    public function getAuthPassword(): string
    {
        throw new LogicException(self::NO_PASSWORD);
    }

    public function getRememberToken(): string
    {
        return '';
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return '';
    }
}
