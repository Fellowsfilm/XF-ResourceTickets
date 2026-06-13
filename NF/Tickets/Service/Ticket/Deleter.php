<?php

namespace VersoBit\ResourceTickets\NF\Tickets\Service\Ticket;

class Deleter extends XFCP_Deleter
{
    public function delete($type, $reason = '')
    {
        $result = parent::delete($type, $reason);

        if ($result)
        {
            $this->disassociateAssociatedResource();
        }

        return $result;
    }

    protected function disassociateAssociatedResource()
    {
        $ticket = $this->ticket;

        // Fetch resource and change `ticket_id` to null (0)
        $resource = $ticket->Resource;

        if ($resource && (int) $resource->ticket_id === (int) $ticket->ticket_id)
        {
            $resource->fastUpdate('ticket_id', 0);
        }
    }
}
