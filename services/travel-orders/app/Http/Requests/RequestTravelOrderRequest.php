<?php

namespace App\Http\Requests;

use App\Http\Rules\Iso8601DateTimeWithTimezone;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Criação de um Pedido de Viagem: Destino, Ida e Volta opcional.
 *
 * Aqui se valida o formato e a existência do Destino no Catálogo; as regras de Ida e Volta
 * (Ida no futuro, Volta depois da Ida) são do agregado TravelOrder.
 */
class RequestTravelOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'destination_id' => ['bail', 'required', 'integer', 'exists:destinations,id'],
            'departure_at' => ['bail', 'required', 'string', new Iso8601DateTimeWithTimezone],
            'return_at' => ['bail', 'nullable', 'string', new Iso8601DateTimeWithTimezone],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'destination_id' => 'Destino',
            'departure_at' => 'Ida',
            'return_at' => 'Volta',
        ];
    }

    public function destinationId(): int
    {
        return $this->safe()->integer('destination_id');
    }

    public function departure(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->safe()->string('departure_at')->toString());
    }

    public function return(): ?DateTimeImmutable
    {
        $return = $this->safe()->string('return_at')->toString();

        return $return === '' ? null : new DateTimeImmutable($return);
    }
}
