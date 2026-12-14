<?php

namespace App\Http\Controllers;

use App\Http\Requests\RequestTravelOrderRequest;
use App\Http\Resources\TravelOrderResource;
use Illuminate\Http\JsonResponse;
use LogicException;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Application\TravelOrder\RequestTravelOrder;
use TravelOrders\Application\TravelOrder\TravelOrderQuery;

/**
 * Criação de um Pedido de Viagem pela Pessoa autenticada, que passa a ser o Solicitante dele.
 */
class RequestTravelOrderController
{
    public function __invoke(
        RequestTravelOrderRequest $request,
        RequestTravelOrder $requestTravelOrder,
        TravelOrderQuery $travelOrders,
        CurrentPerson $currentPerson,
    ): JsonResponse {
        $id = $requestTravelOrder->handle($request->destinationId(), $request->departure(), $request->return());

        $travelOrder = $travelOrders->findVisibleTo($id, $currentPerson->get())
            ?? throw new LogicException('O Pedido de Viagem recém-criado não foi encontrado.');

        return (new TravelOrderResource($travelOrder))
            ->response()
            ->setStatusCode(201)
            ->header('Location', route('travel-orders.show', ['id' => $id->value]));
    }
}
