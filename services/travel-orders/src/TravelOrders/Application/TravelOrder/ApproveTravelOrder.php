<?php

namespace TravelOrders\Application\TravelOrder;

use TravelOrders\Application\Clock;
use TravelOrders\Application\Identity\CurrentPerson;
use TravelOrders\Application\Outbox;
use TravelOrders\Application\Transaction;
use TravelOrders\Domain\TravelOrder\Administrator;
use TravelOrders\Domain\TravelOrder\DecisionNotAllowed;
use TravelOrders\Domain\TravelOrder\TravelOrderId;
use TravelOrders\Domain\TravelOrder\TravelOrderIsNoLongerRequested;
use TravelOrders\Domain\TravelOrder\TravelOrderRepository;

/**
 * Caso de uso: o Administrador autenticado aprova um Pedido de Viagem Solicitado.
 */
final readonly class ApproveTravelOrder
{
    public function __construct(
        private CurrentPerson $currentPerson,
        private TravelOrderRepository $travelOrders,
        private Clock $clock,
        private Transaction $transaction,
        private Outbox $outbox,
    ) {}

    /**
     * @throws DecisionNotAllowed
     * @throws TravelOrderNotFound
     * @throws TravelOrderIsNoLongerRequested
     */
    public function handle(TravelOrderId $id): void
    {
        // Antes de carregar o pedido: quem não é Administrador recebe a mesma recusa, exista o pedido ou não.
        $administrator = Administrator::fromPerson($this->currentPerson->get());

        // A Decisão e o evento dela ficam gravados juntos ou não ficam (transactional outbox, ADR 0002).
        $this->transaction->run(function () use ($id, $administrator): void {
            $travelOrder = $this->travelOrders->find($id) ?? throw new TravelOrderNotFound($id);
            $travelOrder->approve($administrator, $this->clock->now());
            $this->travelOrders->save($travelOrder);

            foreach ($travelOrder->releaseEvents() as $event) {
                $this->outbox->record($event);
            }
        });
    }
}
