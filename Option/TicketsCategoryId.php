<?php

namespace VersoBit\ResourceTickets\Option;

use XF\Option\AbstractOption;

class TicketsCategoryId extends AbstractOption
{
    public static function renderOption(\XF\Entity\Option $option, array $htmlParams)
    {
        /** @var \NF\Tickets\Repository\Category $categoryRepo */
        $categoryRepo = \XF::repository('NF\Tickets:Category');
        $categories = $categoryRepo->getCategoryTitlePairs();

        return self::getSelectRow($option, $htmlParams, $categories);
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
        $category = $resourceTicketRepo->getTicketCategory((int) $value);

        if (!$category)
        {
            $option->error(\XF::phrase('vb_resourcetickets_ticket_category_not_found'), $option->option_id);

            return false;
        }

        if (!$resourceTicketRepo->isTicketCategoryUsable($category, $reason))
        {
            $option->error(\XF::phrase('vb_resourcetickets_ticket_category_unusable', ['reason' => $reason]), $option->option_id);

            return false;
        }

        return true;
    }
}
