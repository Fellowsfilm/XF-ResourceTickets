<?php

namespace VersoBit\ResourceTickets\XFRM\Service\ResourceItem;

class Reassign extends XFCP_Reassign
{
    public function reassignTo(\XF\Entity\User $newUser)
    {
        $resource = $this->resource;
        $oldTicket = $resource->Ticket;

        $reassigned = parent::reassignTo($newUser);

        if ($reassigned && $oldTicket)
        {
            $resourceTickets = $this->resourceTicketManager();
            $newTicket = $resourceTickets->createForReassignedResource($resource, $oldTicket, $newUser);

            if ($newTicket)
            {
                $resourceTickets->closeReassignedOldTicket($resource, $oldTicket, $newUser);
            }
        }

        return $reassigned;
    }

    protected function resourceTicketManager(): \VersoBit\ResourceTickets\Service\ResourceTicket\Manager
    {
        return $this->app->service('VersoBit\ResourceTickets:ResourceTicket\Manager');
    }
}
