<?php

namespace VersoBit\ResourceTickets\XFRM\Service\ResourceUpdate;

class Create extends XFCP_Create
{
    protected function _save()
    {
        $update = parent::_save();

        if ($update->message_state == 'moderated')
        {
            $resourceTickets = $this->resourceTicketManager();

            if ($update->Resource->Ticket)
            {
                $resourceTickets->replyResourceUpdateSubmitted($update);
            }
            else
            {
                $resourceTickets->createForModeratedResourceUpdate($update->Resource, $update);
            }
        }

        return $update;
    }

    protected function resourceTicketManager(): \VersoBit\ResourceTickets\Service\ResourceTicket\Manager
    {
        return $this->app->service('VersoBit\ResourceTickets:ResourceTicket\Manager');
    }
}
