<?php

namespace VersoBit\ResourceTickets\Repository;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Repository;

class ResourceTicket extends Repository
{
    public function getConfiguredCategory()
    {
        return $this->getTicketCategory((int) \XF::options()->versobitResourceTicketsCategoryId);
    }

    public function getTicketCategory(int $categoryId)
    {
        if (!$categoryId)
        {
            return null;
        }

        return $this->finder('NF\Tickets:Category')
            ->where('ticket_category_id', $categoryId)
            ->fetchOne();
    }

    public function getTicketPrefix(int $prefixId)
    {
        if (!$prefixId)
        {
            return null;
        }

        return $this->finder('NF\Tickets:TicketPrefix')
            ->where('prefix_id', $prefixId)
            ->fetchOne();
    }

    public function getTicketStatus(int $statusId)
    {
        if (!$statusId)
        {
            return null;
        }

        foreach (['NF\Tickets:Status', 'NF\Tickets:TicketStatus'] AS $identifier)
        {
            try
            {
                $status = $this->finder($identifier)
                    ->where('status_id', $statusId)
                    ->fetchOne();

                if ($status)
                {
                    return $status;
                }
            }
            catch (\Throwable $e) {}
        }

        return null;
    }

    public function validateRuntimeConfig(string $context, ?int $prefixId = null, ?int $statusId = null): ?array
    {
        $category = $this->getConfiguredCategory();

        if (!$category)
        {
            $this->logConfigurationFailure($context, 'Configured ticket category does not exist.');

            return null;
        }

        if (!$this->isTicketCategoryUsable($category, $reason))
        {
            $this->logConfigurationFailure($context, $reason);

            return null;
        }

        $prefix = null;
        if ($prefixId !== null)
        {
            $prefix = $this->getTicketPrefix($prefixId);

            if (!$prefix)
            {
                $this->logConfigurationFailure($context, 'Configured ticket prefix does not exist.');

                return null;
            }

            if (!$this->isPrefixUsableInCategory($prefix, $category))
            {
                $this->logConfigurationFailure($context, 'Configured ticket prefix is not usable in the configured ticket category.');

                return null;
            }
        }

        $status = null;
        if ($statusId !== null)
        {
            $status = $this->getTicketStatus($statusId);

            if (!$status)
            {
                $this->logConfigurationFailure($context, 'Configured ticket status does not exist.');

                return null;
            }
        }

        return [
            'category' => $category,
            'prefix' => $prefix,
            'status' => $status
        ];
    }

    public function isTicketCategoryUsable($category, ?string &$reason = null): bool
    {
        foreach (['active', 'enabled', 'is_active'] AS $field)
        {
            $value = $this->getEntityValue($category, $field);

            if ($value !== null && !$value)
            {
                $reason = 'Configured ticket category is disabled.';

                return false;
            }
        }

        foreach (['allow_new', 'allow_new_tickets', 'allow_create_tickets'] AS $field)
        {
            $value = $this->getEntityValue($category, $field);

            if ($value !== null && !$value)
            {
                $reason = 'Configured ticket category is not open for new tickets.';

                return false;
            }
        }

        foreach (['category_state', 'state', 'ticket_category_state'] AS $field)
        {
            $value = $this->getEntityValue($category, $field);
            if ($value === null)
            {
                continue;
            }

            $state = strtolower((string) $value);
            if (in_array($state, ['deleted', 'disabled', 'closed'], true))
            {
                $reason = 'Configured ticket category is ' . $state . '.';

                return false;
            }
        }

        $reason = null;

        return true;
    }

    public function getPrefixTitlePairs(?int $categoryId = null): array
    {
        /** @var \XF\Mvc\Entity\ArrayCollection $prefixes */
        $prefixes = \XF::repository('NF\Tickets:TicketPrefix')
            ->findPrefixesForList()
            ->fetch();

        $category = $categoryId ? $this->getTicketCategory($categoryId) : null;
        $pairs = [];

        foreach ($prefixes AS $prefix)
        {
            if ($category && !$this->isPrefixUsableInCategory($prefix, $category))
            {
                continue;
            }

            $pairs[$prefix->prefix_id] = $prefix->title;
        }

        return $pairs;
    }

    public function isPrefixUsableInCategory($prefix, $category): bool
    {
        foreach (['isUsableInCategory', 'isUsableInTicketCategory', 'canUseInCategory'] AS $method)
        {
            if (is_callable([$prefix, $method]))
            {
                try
                {
                    return (bool) $prefix->{$method}($category);
                }
                catch (\Throwable $e) {}
            }
        }

        $categoryId = (int) $this->getEntityValue($category, 'ticket_category_id', 0);

        foreach (['allowed_category_ids', 'ticket_category_ids', 'category_ids', 'allowed_categories'] AS $field)
        {
            $value = $this->getEntityValue($prefix, $field);
            if ($value === null)
            {
                continue;
            }

            $ids = $this->normalizeIdList($value);

            return !$ids || in_array($categoryId, $ids, true);
        }

        foreach (['prefix_cache', 'ticket_prefix_cache', 'allowed_prefix_ids'] AS $field)
        {
            $value = $this->getEntityValue($category, $field);
            if ($value === null)
            {
                continue;
            }

            $ids = $this->normalizeIdList($value);

            return !$ids || in_array((int) $prefix->prefix_id, $ids, true);
        }

        return true;
    }

    public function handleTicketMerge(
        int $targetTicketId,
        array $sourceTicketIds,
        ?int $selectedResourceId = null,
        bool $selectionProvided = false
    ): void
    {
        $targetTicketId = max(0, $targetTicketId);
        $sourceTicketIds = array_values(array_unique(array_filter(array_map('intval', $sourceTicketIds))));
        $sourceTicketIds = array_values(array_diff($sourceTicketIds, [$targetTicketId]));

        if (!$targetTicketId || !$sourceTicketIds)
        {
            return;
        }

        $db = $this->db();
        $resourceTable = $this->resourceTable();
        $ticketIds = array_merge([$targetTicketId], $sourceTicketIds);

        $resources = $db->fetchAll("
            SELECT resource_id, ticket_id, title
            FROM {$resourceTable}
            WHERE ticket_id IN (" . $db->quote($ticketIds) . ")
            ORDER BY resource_id
        ");

        if (!$resources)
        {
            return;
        }

        $targetResources = [];
        $sourceResources = [];

        foreach ($resources AS $resource)
        {
            $ticketId = (int) $resource['ticket_id'];

            if ($ticketId === $targetTicketId)
            {
                $targetResources[] = $resource;
            }
            else
            {
                $sourceResources[] = $resource;
            }
        }

        if (!$sourceResources)
        {
            return;
        }

        $resourceIds = array_map(static function(array $resource): int
        {
            return (int) $resource['resource_id'];
        }, $resources);

        if (count($resourceIds) > 1)
        {
            if (!$selectionProvided)
            {
                throw new \XF\PrintableException(\XF::phrase('vb_resourcetickets_merge_resource_required'));
            }

            if ($selectedResourceId === 0)
            {
                $db->update(
                    $resourceTable,
                    ['ticket_id' => 0],
                    'resource_id IN (' . $db->quote($resourceIds) . ')'
                );

                return;
            }

            if (!$selectedResourceId || !in_array($selectedResourceId, $resourceIds, true))
            {
                throw new \XF\PrintableException(\XF::phrase('vb_resourcetickets_merge_resource_invalid'));
            }

            $db->update(
                $resourceTable,
                ['ticket_id' => $targetTicketId],
                'resource_id = ?',
                [$selectedResourceId]
            );

            $clearedResourceIds = array_values(array_diff($resourceIds, [$selectedResourceId]));
            if ($clearedResourceIds)
            {
                $db->update(
                    $resourceTable,
                    ['ticket_id' => 0],
                    'resource_id IN (' . $db->quote($clearedResourceIds) . ')'
                );
            }

            return;
        }

        if (!$targetResources && count($sourceResources) === 1)
        {
            $db->update(
                $resourceTable,
                ['ticket_id' => $targetTicketId],
                'resource_id = ?',
                [(int) $sourceResources[0]['resource_id']]
            );

            return;
        }
    }

    public function logConfigurationFailure(string $context, string $reason): void
    {
        \XF::logError('[VersoBit ResourceTickets] ' . \XF::phrase('vb_resourcetickets_runtime_config_error', [
            'context' => $context,
            'reason' => $reason
        ]), false);
    }

    public function plainBbCode(string $text): string
    {
        $text = $this->textForDisplay($text);
        $text = preg_replace('/\[(\/?plain)\]/i', '&#91;$1&#93;', $text);

        return '[plain]' . $text . '[/plain]';
    }

    public function bbCodeText(string $text): string
    {
        $text = $this->textForDisplay($text);

        return str_replace(['[', ']'], ['&#91;', '&#93;'], $text);
    }

    public function textForDisplay(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function userBbCode($user): string
    {
        if (!$user)
        {
            return '';
        }

        return '[USER=' . (int) $user->user_id . ']' . $this->bbCodeText((string) $user->username) . '[/USER]';
    }

    public function phraseText(string $phrase, array $params = []): string
    {
        return $this->textForDisplay((string) \XF::phrase($phrase, $params)->render('raw'));
    }

    public function resourceLink($resource): string
    {
        try
        {
            return \XF::app()->router('public')->buildLink('canonical:resources', $resource);
        }
        catch (\Throwable $e)
        {
            return '';
        }
    }

    public function resourceBbCodeLink($resource): string
    {
        $link = $this->resourceLink($resource);
        if (!$link)
        {
            return '';
        }

        return '[URL=' . $link . ']' . $this->bbCodeText((string) $resource->title) . '[/URL]';
    }

    public function resourceUpdateLink($update): string
    {
        try
        {
            return \XF::app()->router('public')->buildLink('canonical:resources/update', $update);
        }
        catch (\Throwable $e)
        {
            return $update->Resource ? $this->resourceLink($update->Resource) : '';
        }
    }

    public function resourceUpdateBbCodeLink($update): string
    {
        $link = $this->resourceUpdateLink($update);
        if (!$link)
        {
            return '';
        }

        return '[URL=' . $link . ']' . $this->bbCodeText((string) $update->title) . '[/URL]';
    }

    protected function getEntityValue($entity, string $key, $default = null)
    {
        if (!$entity)
        {
            return $default;
        }

        try
        {
            if ($entity instanceof Entity && is_callable([$entity, 'isValidColumn']) && !$entity->isValidColumn($key))
            {
                return $default;
            }

            if (is_callable([$entity, 'getValue']))
            {
                return $entity->getValue($key);
            }

            return $entity->{$key};
        }
        catch (\Throwable $e)
        {
            return $default;
        }
    }

    protected function normalizeIdList($value): array
    {
        if ($value === null || $value === '')
        {
            return [];
        }

        if ($value instanceof \Traversable)
        {
            $value = iterator_to_array($value);
        }

        if (is_string($value))
        {
            $decoded = json_decode($value, true);
            if (is_array($decoded))
            {
                $value = $decoded;
            }
            else
            {
                $value = preg_split('/\D+/', $value, -1, PREG_SPLIT_NO_EMPTY);
            }
        }

        if (!is_array($value))
        {
            $value = [$value];
        }

        $ids = [];
        foreach ($value AS $key => $item)
        {
            if (is_array($item))
            {
                if (isset($item['prefix_id']))
                {
                    $ids[] = (int) $item['prefix_id'];
                }
                elseif (isset($item['ticket_category_id']))
                {
                    $ids[] = (int) $item['ticket_category_id'];
                }
                elseif (isset($item['id']))
                {
                    $ids[] = (int) $item['id'];
                }

                continue;
            }

            if (is_numeric($key) && is_numeric($item))
            {
                $ids[] = (int) $item;
            }
            elseif (is_numeric($key) && $item)
            {
                $ids[] = (int) $key;
            }
            elseif (is_numeric($item))
            {
                $ids[] = (int) $item;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    protected function resourceTable(): string
    {
        return $this->em->getEntityStructure('XFRM:ResourceItem')->table;
    }
}
