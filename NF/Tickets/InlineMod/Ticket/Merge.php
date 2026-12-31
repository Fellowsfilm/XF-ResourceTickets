<?php

namespace VersoBit\ResourceTickets\NF\Tickets\InlineMod\Ticket;

use NF\Tickets\Entity\Ticket;
use NF\Tickets\Service\Ticket\Merger;
use XF\Http\Request;
use XF\Mvc\Entity\AbstractCollection;

use function count;

class Merge extends XFCP_Merge
{
    public function getBaseOptions()
    {
        $options = parent::getBaseOptions();
        $options['resource_ticket_merge_choice'] = null;
        $options['resource_ticket_merge_resource_id'] = null;
        $options['resource_ticket_merge_choice_provided'] = false;

        return $options;
    }

    protected function canApplyInternal(AbstractCollection $entities, array $options, &$error)
    {
        if (!parent::canApplyInternal($entities, $options, $error))
        {
            return false;
        }

        if (!$this->hasResourceMergeConflict($entities))
        {
            return true;
        }

        if (!$options['resource_ticket_merge_choice_provided'])
        {
            return true;
        }

        if (!$this->isValidResourceMergeChoice($entities, $options['resource_ticket_merge_choice']))
        {
            $error = \XF::phrase('vb_resourcetickets_merge_resource_invalid');

            return false;
        }

        return true;
    }

    protected function applyInternal(AbstractCollection $entities, array $options)
    {
        if (!$options['target_ticket_id'])
        {
            throw new \InvalidArgumentException("No target ticket selected");
        }

        $source = $entities->toArray();
        $target = $source[$options['target_ticket_id']];
        unset($source[$options['target_ticket_id']]);

        /** @var Merger $merger */
        $merger = $this->app()->service('NF\Tickets:Ticket\Merger', $target);

        if (is_callable([$merger, 'setResourceTicketMergeResourceId']))
        {
            $merger->setResourceTicketMergeResourceId(
                $options['resource_ticket_merge_resource_id'],
                (bool) $options['resource_ticket_merge_choice_provided']
            );
        }

        if ($options['alert'])
        {
            $merger->setSendAlert(true, $options['alert_reason']);
        }

        $merger->merge($source);

        $this->returnUrl = $this->app()->router()->buildLink('tickets', $target);
    }

    public function renderForm(AbstractCollection $entities, \XF\Mvc\Controller $controller)
    {
        $resourceMergeChoices = $this->getResourceMergeChoices($entities);

        $viewParams = [
            'tickets' => $entities,
            'total' => count($entities),
            'first' => $entities->first(),
            'resourceTicketMergeChoices' => $resourceMergeChoices,
            'resourceTicketMergeRequired' => count($resourceMergeChoices) > 1,
        ];

        return $controller->view(
            'NF\Tickets:Public:InlineMod\Ticket\Merge',
            'nf_tickets_inline_mod_ticket_merge',
            $viewParams
        );
    }

    public function getFormOptions(AbstractCollection $entities, Request $request)
    {
        $options = parent::getFormOptions($entities, $request);
        $choice = trim($request->filter('resource_ticket_merge_choice', 'str'), " \n\r\t\v\0");

        $options['resource_ticket_merge_choice'] = $choice;
        $options['resource_ticket_merge_resource_id'] = $this->getResourceIdFromChoice($choice);
        $options['resource_ticket_merge_choice_provided'] = $request->exists('resource_ticket_merge_choice');

        return $options;
    }

    protected function hasResourceMergeConflict(AbstractCollection $entities): bool
    {
        return count($this->getResourceMergeChoices($entities)) > 1;
    }

    protected function isValidResourceMergeChoice(AbstractCollection $entities, ?string $choice): bool
    {
        if ($choice === 'none')
        {
            return true;
        }

        $resourceId = $this->getResourceIdFromChoice($choice);
        if (!$resourceId)
        {
            return false;
        }

        $choices = $this->getResourceMergeChoices($entities);

        return isset($choices[$resourceId]);
    }

    protected function getResourceIdFromChoice(?string $choice): ?int
    {
        if (!$choice || $choice === 'none')
        {
            return $choice === 'none' ? 0 : null;
        }

        if (!preg_match('/^resource:(\d+)$/', $choice, $match))
        {
            return null;
        }

        return (int) $match[1];
    }

    protected function getResourceMergeChoices(AbstractCollection $entities): array
    {
        $choices = [];

        foreach ($entities AS $ticket)
        {
            /** @var Ticket $ticket */
            $resource = $ticket->Resource;
            if (!$resource)
            {
                continue;
            }

            $choices[(int) $resource->resource_id] = [
                'resource_id' => (int) $resource->resource_id,
                'resource_title' => (string) $resource->title,
                'ticket_id' => (int) $ticket->ticket_id,
                'ticket_title' => (string) $ticket->title,
            ];
        }

        return $choices;
    }
}
