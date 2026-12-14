<?php

namespace TravelOrders\Infrastructure\TravelOrder;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use TravelOrders\Infrastructure\DestinationCatalog\DestinationModel;

/**
 * Persistência de um Pedido de Viagem.
 *
 * Só infraestrutura: o repositório mapeia este model para o agregado TravelOrder e a consulta
 * de leitura para TravelOrderView; ele nunca é usado como entidade de domínio (ADR 0001 do serviço).
 *
 * @property int $id chave interna
 * @property string $uuid identificador público
 * @property string $requester_id
 * @property string $requester_name
 * @property string $requester_email
 * @property int $destination_id
 * @property CarbonImmutable $departure_at
 * @property CarbonImmutable|null $return_at
 * @property string $status
 * @property string|null $decided_by_id
 * @property string|null $decided_by_name
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read DestinationModel $destination
 */
#[Table(name: 'travel_orders')]
final class TravelOrderModel extends Model
{
    protected function casts(): array
    {
        return [
            'destination_id' => 'integer',
            'departure_at' => 'immutable_datetime',
            'return_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<DestinationModel, $this>
     */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(DestinationModel::class);
    }
}
