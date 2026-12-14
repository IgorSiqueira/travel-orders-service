<?php

namespace App\Http\Controllers;

use App\Http\Resources\TravelOrderResource;
use LogicException;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Application\TravelOrder\ApproveTravelOrder;
use TravelOrders\Application\TravelOrder\TravelOrderQuery;
use TravelOrders\Domain\TravelOrder\TravelOrderId;

/**
 * Decisão de aprovar um Pedido de Viagem Solicitado, tomada por um Administrador.
 */
class ApproveTravelOrderController
{
    public function __invoke(string $id, ApproveTravelOrder $approveTravelOrder, TravelOrderQuery $travelOrders, CurrentPerson $currentPerson): TravelOrderResource
    {
        $travelOrderId = TravelOrderId::fromString($id);
        $approveTravelOrder->handle($travelOrderId);

        return new TravelOrderResource(
            $travelOrders->findVisibleTo($travelOrderId, $currentPerson->get())
                ?? throw new LogicException('O Pedido de Viagem recém-aprovado não foi encontrado.'),
        );
    }
}
