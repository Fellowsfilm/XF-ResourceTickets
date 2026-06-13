<?php

namespace VersoBit\ResourceTickets\Cli\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Reconcile extends Command
{
    protected function configure()
    {
        $this
            ->setName('versobit-resource-tickets:reconcile')
            ->setDescription('Reports and repairs XFRM resource to NixFifty ticket linkage issues.')
            ->addOption('repair', null, InputOption::VALUE_NONE, 'Apply supported repairs. Without this option the command only reports.')
            ->addOption('notify', null, InputOption::VALUE_NONE, 'Send ticket notifications when repair mode creates missing visible-resource tickets.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $repair = (bool) $input->getOption('repair');

        $output->writeln($repair
            ? '<info>Resource ticket reconciliation repair</info>'
            : '<info>Resource ticket reconciliation dry run</info>'
        );

        $before = $this->buildReport();
        $this->writeReport($output, 'Before', $before);

        if (!$repair)
        {
            $output->writeln('<comment>Dry run only. Re-run with --repair to apply supported repairs.</comment>');

            return 0;
        }

        $this->repairBrokenLinks($before['broken_links']);
        $this->repairDeletedResourceLinks($before['deleted_resource_links']);
        $this->repairDuplicateTicketLinks($before['duplicate_ticket_links']);
        $this->repairApprovedResourceTicketState($before['approved_resource_mismatches']);

        $afterLinkRepair = $this->buildReport();
        $this->repairMissingVisibleResourceTickets($afterLinkRepair['visible_resources_missing_tickets'], (bool) $input->getOption('notify'), $output);

        $after = $this->buildReport();
        $this->writeReport($output, 'After', $after);

        return 0;
    }

    protected function buildReport(): array
    {
        $db = \XF::db();
        $resourceTable = $this->quote($this->entityTable('XFRM:ResourceItem'));
        $ticketTable = $this->quote($this->entityTable('NF\Tickets:Ticket'));

        $acceptedPrefixId = (int) \XF::options()->versobitResourceTicketsAcceptedPrefixId;
        $resolvedStatusId = (int) \XF::options()->nftResolvedStatus;

        return [
            'broken_links' => $db->fetchAll("
                SELECT r.resource_id, r.title, r.ticket_id
                FROM {$resourceTable} AS r
                LEFT JOIN {$ticketTable} AS t ON t.ticket_id = r.ticket_id
                WHERE r.ticket_id > 0
                    AND t.ticket_id IS NULL
                ORDER BY r.resource_id
            "),
            'visible_resources_missing_tickets' => $db->fetchAll("
                SELECT r.resource_id, r.title
                FROM {$resourceTable} AS r
                WHERE r.resource_state = 'visible'
                    AND (r.ticket_id IS NULL OR r.ticket_id = 0)
                ORDER BY r.resource_id
            "),
            'deleted_resource_links' => $db->fetchAll("
                SELECT r.resource_id, r.title, r.ticket_id
                FROM {$resourceTable} AS r
                WHERE r.resource_state = 'deleted'
                    AND r.ticket_id > 0
                ORDER BY r.resource_id
            "),
            'duplicate_ticket_links' => $db->fetchAll("
                SELECT r.ticket_id, COUNT(*) AS resource_count, GROUP_CONCAT(r.resource_id ORDER BY r.resource_id) AS resource_ids
                FROM {$resourceTable} AS r
                WHERE r.ticket_id > 0
                GROUP BY r.ticket_id
                HAVING COUNT(*) > 1
                ORDER BY r.ticket_id
            "),
            'approved_resource_mismatches' => $db->fetchAll("
                SELECT r.resource_id, r.title, r.ticket_id, t.status_id, t.prefix_id
                FROM {$resourceTable} AS r
                INNER JOIN {$ticketTable} AS t ON t.ticket_id = r.ticket_id
                WHERE r.resource_state = 'visible'
                    AND r.ticket_id > 0
                    AND (t.status_id <> ? OR t.prefix_id <> ?)
                ORDER BY r.resource_id
            ", [$resolvedStatusId, $acceptedPrefixId])
        ];
    }

    protected function writeReport(OutputInterface $output, string $label, array $report): void
    {
        $output->writeln('');
        $output->writeln("<comment>{$label}</comment>");

        foreach ($report AS $key => $rows)
        {
            $output->writeln(sprintf('  %s: %d', $key, count($rows)));
        }
    }

    protected function repairBrokenLinks(array $rows): void
    {
        $this->clearResourceTicketIds($this->pluckIds($rows, 'resource_id'));
    }

    protected function repairDeletedResourceLinks(array $rows): void
    {
        $this->clearResourceTicketIds($this->pluckIds($rows, 'resource_id'));
    }

    protected function repairDuplicateTicketLinks(array $rows): void
    {
        $resourceIdsToClear = [];

        foreach ($rows AS $row)
        {
            $resourceIds = array_map('intval', explode(',', (string) $row['resource_ids']));
            sort($resourceIds);
            array_shift($resourceIds);

            $resourceIdsToClear = array_merge($resourceIdsToClear, $resourceIds);
        }

        $this->clearResourceTicketIds($resourceIdsToClear);
    }

    protected function repairApprovedResourceTicketState(array $rows): void
    {
        $ticketIds = $this->pluckIds($rows, 'ticket_id');

        if (!$ticketIds)
        {
            return;
        }

        if (!\XF::repository('VersoBit\ResourceTickets:ResourceTicket')->validateRuntimeConfig(
            'repair_approved_resource_ticket_state',
            (int) \XF::options()->versobitResourceTicketsAcceptedPrefixId,
            (int) \XF::options()->nftResolvedStatus
        ))
        {
            return;
        }

        \XF::db()->update(
            $this->entityTable('NF\Tickets:Ticket'),
            [
                'status_id' => (int) \XF::options()->nftResolvedStatus,
                'prefix_id' => (int) \XF::options()->versobitResourceTicketsAcceptedPrefixId
            ],
            'ticket_id IN (' . \XF::db()->quote($ticketIds) . ')'
        );
    }

    protected function repairMissingVisibleResourceTickets(array $rows, bool $sendNotifications, OutputInterface $output): void
    {
        $resourceIds = $this->pluckIds($rows, 'resource_id');

        if (!$resourceIds)
        {
            return;
        }

        if (!\XF::repository('VersoBit\ResourceTickets:ResourceTicket')->validateRuntimeConfig(
            'repair_missing_visible_resource_ticket',
            (int) \XF::options()->versobitResourceTicketsAcceptedPrefixId,
            (int) \XF::options()->nftResolvedStatus
        ))
        {
            return;
        }

        $resources = \XF::finder('XFRM:ResourceItem')
            ->where('resource_id', $resourceIds)
            ->fetch();

        /** @var \VersoBit\ResourceTickets\Service\ResourceTicket\Manager $manager */
        $manager = \XF::service('VersoBit\ResourceTickets:ResourceTicket\Manager');

        foreach ($resources AS $resource)
        {
            try
            {
                $manager->createForApprovedResource($resource, $sendNotifications);
            }
            catch (\Throwable $e)
            {
                \XF::logError('[VersoBit ResourceTickets] Failed to repair missing ticket for resource ' . $resource->resource_id . ': ' . $e->getMessage(), false);
                $output->writeln('<error>Failed to create ticket for resource ' . $resource->resource_id . '. See server error log.</error>');
            }
        }
    }

    protected function clearResourceTicketIds(array $resourceIds): void
    {
        $resourceIds = array_values(array_unique(array_filter(array_map('intval', $resourceIds))));

        if (!$resourceIds)
        {
            return;
        }

        \XF::db()->update(
            $this->entityTable('XFRM:ResourceItem'),
            ['ticket_id' => 0],
            'resource_id IN (' . \XF::db()->quote($resourceIds) . ')'
        );
    }

    protected function pluckIds(array $rows, string $key): array
    {
        $ids = [];

        foreach ($rows AS $row)
        {
            if (isset($row[$key]))
            {
                $ids[] = (int) $row[$key];
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    protected function entityTable(string $identifier): string
    {
        return \XF::em()->getEntityStructure($identifier)->table;
    }

    protected function quote(string $identifier): string
    {
        $db = \XF::db();

        if (is_callable([$db, 'quoteIdentifier']))
        {
            return $db->quoteIdentifier($identifier);
        }

        return '`' . str_replace('`', '``', $identifier) . '`';
    }
}
