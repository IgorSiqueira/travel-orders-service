<?php

namespace App\Http\Controllers;

use App\Http\Resources\TravelOrderResource;
use LogicException;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Application\TravelOrder\CancelTravelOrder;
use TravelOrders\Application\TravelOrder\TravelOrderQuery;
use TravelOrders\Domain\TravelOrder\TravelOrderId;

/**
 * Decisão de cancelar um Pedido de Viagem Solicitado, tomada por um Administrador.
 */
class CancelTravelOrderController
{
    public function __invoke(string $id, CancelTravelOrder $cancelTravelOrder, TravelOrderQuery $travelOrders, CurrentPerson $currentPerson): TravelOrderResource
    {
        $travelOrderId = TravelOrderId::fromString($id);
        $cancelTravelOrder->handle($travelOrderId);

        return new TravelOrderResource(
            $travelOrders->findVisibleTo($travelOrderId, $currentPerson->get())
                ?? throw new LogicException('O Pedido de Viagem recém-cancelado não foi encontrado.'),
        );
    }
}
