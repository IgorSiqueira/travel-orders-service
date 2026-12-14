<?php

namespace App\Http\Requests;

use App\Http\Rules\Iso8601DateTimeWithTimezone;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use TravelOrders\Application\TravelOrder\TravelOrderFilters;
use TravelOrders\Application\TravelOrder\TravelOrderSort;
use TravelOrders\Domain\TravelOrder\TravelOrderStatus;

/**
 * Listagem de Pedidos de Viagem: filtros, ordenação e paginação pela query string.
 *
 * Parâmetro vazio vale como não informado. Datas em ISO 8601 com fuso horário, como na criação.
 */
class ListTravelOrdersRequest extends FormRequest
{
    private const DEFAULT_PER_PAGE = 15;

    private const MAX_PER_PAGE = 100;

    /**
     * Pares de data inicial e data final das faixas de datas.
     */
    private const DATE_RANGES = [
        'created_from' => 'created_to',
        'travel_from' => 'travel_to',
    ];

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        $dateTime = ['bail', 'nullable', 'string', new Iso8601DateTimeWithTimezone];

        return [
            'status' => ['bail', 'nullable', 'string', Rule::enum(TravelOrderStatus::class)],
            'destination_id' => ['bail', 'nullable', 'integer'],
            'destination' => ['bail', 'nullable', 'string', 'max:100'],
            // Para o Solicitante o filtro só restringe os próprios pedidos: a visibilidade vem antes dos filtros.
            'requester_id' => ['bail', 'nullable', 'string', 'max:255'],
            'created_from' => $dateTime,
            'created_to' => $dateTime,
            'travel_from' => $dateTime,
            'travel_to' => $dateTime,
            'sort' => ['bail', 'nullable', 'string', Rule::enum(TravelOrderSort::class)],
            'page' => ['bail', 'nullable', 'integer', 'min:1'],
            'per_page' => ['bail', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => 'status',
            'destination_id' => 'Destino',
            'destination' => 'nome do Destino',
            'requester_id' => 'Solicitante',
            'created_from' => 'data inicial da criação',
            'created_to' => 'data final da criação',
            'travel_from' => 'data inicial do período da viagem',
            'travel_to' => 'data final do período da viagem',
            'sort' => 'ordenação',
            'page' => 'página',
            'per_page' => 'itens por página',
        ];
    }

    /**
     * Data final de faixa antes da data inicial é recusada. Só se compara quando as duas são datas
     * válidas, para não acusar a data final por causa de uma data inicial mal escrita.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach (self::DATE_RANGES as $from => $to) {
                    if ($validator->errors()->hasAny([$from, $to])) {
                        continue;
                    }

                    $start = $this->dateTime($from);
                    $end = $this->dateTime($to);

                    if ($start !== null && $end !== null && $end < $start) {
                        $validator->errors()->add($to, __("validation.custom.{$to}.after_start"));
                    }
                }
            },
        ];
    }

    public function filters(): TravelOrderFilters
    {
        $input = $this->safe();

        return new TravelOrderFilters(
            status: $input->enum('status', TravelOrderStatus::class),
            destinationId: $input->filled('destination_id') ? $input->integer('destination_id') : null,
            destinationName: $input->filled('destination') ? $input->string('destination')->toString() : null,
            requesterId: $input->filled('requester_id') ? $input->string('requester_id')->toString() : null,
            createdFrom: $this->dateTime('created_from'),
            createdTo: $this->dateTime('created_to'),
            travelFrom: $this->dateTime('travel_from'),
            travelTo: $this->dateTime('travel_to'),
        );
    }

    public function sort(): TravelOrderSort
    {
        return $this->safe()->enum('sort', TravelOrderSort::class) ?? TravelOrderSort::CreatedAt;
    }

    /**
     * @return positive-int
     */
    public function page(): int
    {
        return max(1, $this->safe()->integer('page'));
    }

    /**
     * @return positive-int
     */
    public function perPage(): int
    {
        // Sem per_page (ou com ele vazio) vale o padrão; zero e negativos já foram recusados na validação.
        return max(1, $this->safe()->integer('per_page') ?: self::DEFAULT_PER_PAGE);
    }

    /**
     * A data do parâmetro, já validada como ISO 8601 com fuso horário, ou nula se não foi informada.
     *
     * Lê da entrada e não de safe() porque também é usada no after(), quando os dados validados
     * ainda não estão disponíveis; ali só é chamada para campos sem erro.
     */
    private function dateTime(string $key): ?DateTimeImmutable
    {
        $value = $this->input($key);

        return is_string($value) && $value !== '' ? new DateTimeImmutable($value) : null;
    }
}
