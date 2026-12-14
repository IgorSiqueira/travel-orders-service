<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListTravelOrdersRequest;
use App\Http\Resources\TravelOrderCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Application\TravelOrder\TravelOrderQuery;

/**
 * Listagem paginada dos Pedidos de Viagem visíveis para a Pessoa: os próprios para o
 * Solicitante, os de todos para o Administrador.
 */
class ListTravelOrdersController
{
    public function __invoke(ListTravelOrdersRequest $request, TravelOrderQuery $travelOrders, CurrentPerson $currentPerson): TravelOrderCollection
    {
        $page = $travelOrders->listVisibleTo(
            $currentPerson->get(),
            $request->filters(),
            $request->sort(),
            $request->page(),
            $request->perPage(),
        );

        $paginator = new LengthAwarePaginator($page->travelOrders, $page->total, $page->perPage, $page->page, [
            // Pelo gerador de URLs, e não pela requisição, para valer a URL pública em produção.
            'path' => url()->current(),
        ]);

        return new TravelOrderCollection($paginator->withQueryString());
    }
}
