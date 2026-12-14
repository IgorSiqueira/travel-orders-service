<?php

namespace App\Http\Requests;

use App\Http\Rules\Iso8601DateTimeWithTimezone;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use TravelOrders\Application\TravelOrder\TravelOrderChanges;

/**
 * Edição de um Pedido de Viagem: Destino, Ida e Volta, todos opcionais.
 *
 * Campo ausente fica como está; `return_at: null` remove a Volta. Destino e Ida, quando enviados,
 * não podem ser nulos. Como na criação, aqui se valida o formato e o Catálogo de Destinos; as regras
 * de Ida e Volta são do agregado TravelOrder.
 */
class EditTravelOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'destination_id' => ['bail', 'sometimes', 'required', 'integer', 'exists:destinations,id'],
            'departure_at' => ['bail', 'sometimes', 'required', 'string', new Iso8601DateTimeWithTimezone],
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

    public function changes(): TravelOrderChanges
    {
        $input = $this->safe();
        $return = $input->string('return_at')->toString();

        return new TravelOrderChanges(
            destinationId: $input->has('destination_id') ? $input->integer('destination_id') : null,
            departure: $input->has('departure_at') ? new DateTimeImmutable($input->string('departure_at')->toString()) : null,
            returnInformed: $input->has('return_at'),
            return: $return === '' ? null : new DateTimeImmutable($return),
        );
    }
}
