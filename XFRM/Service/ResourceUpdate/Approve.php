<?php

namespace VersoBit\ResourceTickets\XFRM\Service\ResourceUpdate;

class Approve extends XFCP_Approve
{
    protected function onApprove()
    {
        parent::onApprove();

        $update = $this->update;
        $resourceTickets = $this->resourceTicketManager();

        if ($update->Resource->Ticket)
        {
            $resourceTickets->replyResourceUpdateApproved($update);
        }
        else
        {
            $resourceTickets->createForApprovedResourceUpdate($update);
        }
    }

    protected function resourceTicketManager(): \VersoBit\ResourceTickets\Service\ResourceTicket\Manager
    {
        return $this->app->service('VersoBit\ResourceTickets:ResourceTicket\Manager');
    }
}
