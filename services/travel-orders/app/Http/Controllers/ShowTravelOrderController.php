<?php

namespace App\Http\Controllers;

use App\Http\Resources\TravelOrderResource;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Application\TravelOrder\TravelOrderQuery;
use TravelOrders\Domain\TravelOrder\TravelOrderId;

/**
 * Consulta de um Pedido de Viagem pelo identificador.
 *
 * Pedido de outro Solicitante responde 404, como um inexistente, para não revelar que ele existe.
 */
class ShowTravelOrderController
{
    public function __invoke(string $id, TravelOrderQuery $travelOrders, CurrentPerson $currentPerson): TravelOrderResource
    {
        $travelOrder = $travelOrders->findVisibleTo(TravelOrderId::fromString($id), $currentPerson->get())
            ?? throw new NotFoundHttpException;

        return new TravelOrderResource($travelOrder);
    }
}
