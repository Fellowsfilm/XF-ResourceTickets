<?php

namespace VersoBit\ResourceTickets\Option;

use XF\Option\AbstractOption;

class TicketsAwaitingApprovalPrefixId extends AbstractOption
{
    public static function renderOption(\XF\Entity\Option $option, array $htmlParams)
    {
        /** @var \VersoBit\ResourceTickets\Repository\ResourceTicket $resourceTicketRepo */
        $resourceTicketRepo = \XF::repository('VersoBit\ResourceTickets:ResourceTicket');
        $prefixes = $resourceTicketRepo->getPrefixTitlePairs((int) \XF::options()->versobitResourceTicketsCategoryId);

        return self::getSelectRow($option, $htmlParams, $prefixes);
    }

    public static function verifyOption(&$value, \XF\Entity\Option $option)
    {
        if (!$value)
        {
            $value = null;

            return true;
        }

        /** @var \VersoBit\ResourceTickets\Repository\ResourceTicket $resourceTicketRepo */
        $resourceTicketRepo = \XF::repository('VersoBit\ResourceTickets:ResourceTicket');
        $prefix = $resourceTicketRepo->getTicketPrefix((int) $value);

        if (!$prefix)
        {
            $option->error(\XF::phrase('vb_resourcetickets_ticket_prefix_not_found'), $option->option_id);

            return false;
        }

        $category = $resourceTicketRepo->getConfiguredCategory();
        if ($category && !$resourceTicketRepo->isPrefixUsableInCategory($prefix, $category))
        {
            $option->error(\XF::phrase('vb_resourcetickets_ticket_prefix_not_usable_in_category'), $option->option_id);

            return false;
        }

        return true;
    }
}
