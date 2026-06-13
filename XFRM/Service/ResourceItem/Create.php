<?php

namespace VersoBit\ResourceTickets\XFRM\Service\ResourceItem;

class Create extends XFCP_Create
{
    protected function _save()
    {
        $resource = parent::_save();

        if ($resource->resource_state == 'moderated')
        {
            $this->resourceTicketManager()->createForModeratedResource($resource);
        }

        return $resource;
    }

    protected function resourceTicketManager(): \VersoBit\ResourceTickets\Service\ResourceTicket\Manager
    {
        return $this->app->service('VersoBit\ResourceTickets:ResourceTicket\Manager');
    }
}
