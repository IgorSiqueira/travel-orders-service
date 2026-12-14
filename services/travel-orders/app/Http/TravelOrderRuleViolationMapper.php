<?php

namespace App\Http;

use Illuminate\Validation\ValidationException;
use LogicException;
use TravelOrders\Domain\TravelOrder\DepartureMustBeInTheFuture;
use TravelOrders\Domain\TravelOrder\ReturnMustBeAfterDeparture;
use TravelOrders\Domain\TravelOrder\TravelOrderRuleViolation;

/**
 * Traduz as violações das regras do agregado Pedido de Viagem em erro de validação (422) no
 * campo da API a que cada uma se refere, com a mensagem em pt-BR de lang/pt_BR/validation.php.
 */
final class TravelOrderRuleViolationMapper
{
    /**
     * Campo da API e chave da mensagem de cada violação.
     */
    private const FIELDS = [
        DepartureMustBeInTheFuture::class => ['departure_at', 'validation.custom.departure_at.in_the_future'],
        ReturnMustBeAfterDeparture::class => ['return_at', 'validation.custom.return_at.after_departure'],
    ];

    public static function toValidationException(TravelOrderRuleViolation $violation): ValidationException
    {
        [$field, $message] = self::FIELDS[$violation::class]
            ?? throw new LogicException(sprintf('Violação sem campo da API: %s', $violation::class), previous: $violation);

        return ValidationException::withMessages([$field => __($message)]);
    }
}
