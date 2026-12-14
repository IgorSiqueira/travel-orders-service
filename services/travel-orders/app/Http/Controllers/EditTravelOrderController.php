<?php

namespace App\Http\Controllers;

use App\Http\Requests\EditTravelOrderRequest;
use App\Http\Resources\TravelOrderResource;
use LogicException;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Application\TravelOrder\EditTravelOrder;
use TravelOrders\Application\TravelOrder\TravelOrderQuery;
use TravelOrders\Domain\TravelOrder\TravelOrderId;

/**
 * Edição de um Pedido de Viagem Solicitado pelo próprio Solicitante.
 *
 * Pedido de outra Pessoa responde 404 (TravelOrderNotFound, traduzido em ProblemDetails), como um
 * inexistente, inclusive para o Administrador, que vê os pedidos alheios mas não os edita.
 */
class EditTravelOrderController
{
    public function __invoke(
        string $id,
        EditTravelOrderRequest $request,
        EditTravelOrder $editTravelOrder,
        TravelOrderQuery $travelOrders,
        CurrentPerson $currentPerson,
    ): TravelOrderResource {
        $travelOrderId = TravelOrderId::fromString($id);

        $editTravelOrder->handle($travelOrderId, $request->changes());

        $travelOrder = $travelOrders->findVisibleTo($travelOrderId, $currentPerson->get())
            ?? throw new LogicException('O Pedido de Viagem recém-editado não foi encontrado.');

        return new TravelOrderResource($travelOrder);
    }
}
