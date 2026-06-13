<?php

namespace VersoBit\ResourceTickets\NF\Tickets\Service\Ticket;

class Merger extends XFCP_Merger
{
    protected $resourceTicketMergeResourceId = null;
    protected $resourceTicketMergeChoiceProvided = false;

    public function setResourceTicketMergeResourceId(?int $resourceId, bool $choiceProvided = true): void
    {
        $this->resourceTicketMergeResourceId = $resourceId;
        $this->resourceTicketMergeChoiceProvided = $choiceProvided;
    }

    protected function moveDataToTarget()
    {
        parent::moveDataToTarget();

        /** @var \VersoBit\ResourceTickets\Repository\ResourceTicket $resourceTicketRepo */
        $resourceTicketRepo = \XF::repository('VersoBit\ResourceTickets:ResourceTicket');
        $resourceTicketRepo->handleTicketMerge(
            (int) $this->target->ticket_id,
            array_keys($this->sourceTickets),
            $this->resourceTicketMergeResourceId,
            $this->resourceTicketMergeChoiceProvided
        );
    }
}
