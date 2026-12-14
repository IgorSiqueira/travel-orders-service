<?php

namespace TravelOrders\Domain\TravelOrder;

/**
 * Quem não é Administrador tentou aprovar ou cancelar um Pedido de Viagem.
 */
final class OnlyAnAdministratorDecides extends DecisionNotAllowed
{
    public function __construct()
    {
        parent::__construct('Só um Administrador pode aprovar ou cancelar um Pedido de Viagem.');
    }
}
