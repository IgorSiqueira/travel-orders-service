<?php

namespace TravelOrders\Application\TravelOrder;

use TravelOrders\Application\Clock;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Application\Transaction;
use TravelOrders\Domain\TravelOrder\DepartureTime;
use TravelOrders\Domain\TravelOrder\DestinationId;
use TravelOrders\Domain\TravelOrder\OnlyTheRequesterEdits;
use TravelOrders\Domain\TravelOrder\ReturnTime;
use TravelOrders\Domain\TravelOrder\TravelOrderId;
use TravelOrders\Domain\TravelOrder\TravelOrderIsNoLongerRequested;
use TravelOrders\Domain\TravelOrder\TravelOrderRepository;
use TravelOrders\Domain\TravelOrder\TravelOrderRuleViolation;

/**
 * Caso de uso: o Solicitante altera Destino, Ida e Volta do próprio Pedido de Viagem Solicitado.
 *
 * O que não vier nas mudanças fica como está; as regras de Ida e Volta valem no pedido resultante.
 */
final readonly class EditTravelOrder
{
    public function __construct(
        private CurrentPerson $currentPerson,
        private TravelOrderRepository $travelOrders,
        private Clock $clock,
        private Transaction $transaction,
    ) {}

    /**
     * @throws TravelOrderNotFound quando o pedido não existe ou é de outra Pessoa
     * @throws TravelOrderIsNoLongerRequested
     * @throws TravelOrderRuleViolation
     */
    public function handle(TravelOrderId $id, TravelOrderChanges $changes): void
    {
        // O pedido fica travado da leitura à gravação: uma Decisão simultânea espera a edição
        // terminar, em vez de ser apagada quando a edição grava o pedido carregado antes dela.
        $this->transaction->run(fn () => $this->edit($id, $changes));
    }

    /**
     * @throws TravelOrderNotFound
     * @throws TravelOrderIsNoLongerRequested
     * @throws TravelOrderRuleViolation
     */
    private function edit(TravelOrderId $id, TravelOrderChanges $changes): void
    {
        $travelOrder = $this->travelOrders->find($id) ?? throw new TravelOrderNotFound;

        $return = $travelOrder->return();
        if ($changes->returnInformed) {
            $return = $changes->return === null ? null : ReturnTime::fromDateTime($changes->return);
        }

        try {
            $travelOrder->edit(
                $this->currentPerson->get(),
                $changes->destinationId === null ? $travelOrder->destination() : new DestinationId($changes->destinationId),
                $changes->departure === null ? $travelOrder->departure() : DepartureTime::fromDateTime($changes->departure),
                $return,
                $this->clock->now(),
            );
        } catch (OnlyTheRequesterEdits $exception) {
            throw new TravelOrderNotFound($exception);
        }

        $this->travelOrders->save($travelOrder);
    }
}
