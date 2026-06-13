<?php

namespace VersoBit\ResourceTickets\XFRM\Service\ResourceItem;

class Approve extends XFCP_Approve
{
    protected function onApprove()
    {
        parent::onApprove();

        $resource = $this->resource;
        $resourceTickets = $this->resourceTicketManager();

        if ($resource->Ticket)
        {
            $resourceTickets->replyResourceApproved($resource);
        }
        else
        {
            $resourceTickets->createForApprovedResource($resource);
        }
    }

    protected function resourceTicketManager(): \VersoBit\ResourceTickets\Service\ResourceTicket\Manager
    {
        return $this->app->service('VersoBit\ResourceTickets:ResourceTicket\Manager');
    }
}
