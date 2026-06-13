<?php

namespace VersoBit\ResourceTickets\Service\ResourceTicket;

use XF\Service\AbstractService;

class Manager extends AbstractService
{
    public function createForModeratedResource($resource, bool $sendNotifications = true)
    {
        $config = $this->repo()->validateRuntimeConfig(
            'create_moderated_resource_ticket',
            (int) \XF::options()->versobitResourceTicketsAwaitingApprovalPrefixId
        );

        if (!$config)
        {
            return null;
        }

        $ticket = null;

        \XF::asVisitor($resource->User, function() use ($resource, $config, $sendNotifications, &$ticket)
        {
            $ticketCreateService = $this->app->service('NF\Tickets:Ticket\Creator', $config['category']);
            $this->prepareAutomatedService($ticketCreateService);
            $ticketCreateService->setContent(
                (string) \XF::phrase('vb_resourcetickets_new_resource_ticket_title', [
                    'resource_title' => $resource->title
                ]),
                (string) \XF::phrase('vb_resourcetickets_new_resource_ticket_body', [
                    'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                    'resource_author' => $this->repo()->userBbCode($resource->User),
                    'resource_link' => $this->repo()->resourceLink($resource)
                ]),
                false
            );
            $ticketCreateService->setPrefix((int) \XF::options()->versobitResourceTicketsAwaitingApprovalPrefixId);
            $ticketCreateService->save();

            $ticket = $ticketCreateService->getTicket();
            $this->watchTicketForUser($ticket, $resource->User);

            if ($sendNotifications)
            {
                $ticketCreateService->sendNotifications();
            }

            $resource->fastUpdate('ticket_id', $ticket->ticket_id);
        });

        return $ticket;
    }

    public function replyResourceApproved($resource, bool $sendNotifications = true): bool
    {
        if (!$resource->Ticket)
        {
            return false;
        }

        $config = $this->repo()->validateRuntimeConfig(
            'reply_resource_approved',
            (int) \XF::options()->versobitResourceTicketsAcceptedPrefixId,
            (int) \XF::options()->nftResolvedStatus
        );

        if (!$config)
        {
            return false;
        }

        $replyUser = \XF::visitor();

        \XF::asVisitor($replyUser, function() use ($resource, $sendNotifications)
        {
            $ticketReplyService = $this->app->service('NF\Tickets:Ticket\Replier', $resource->Ticket);
            $this->prepareAutomatedService($ticketReplyService);
            $ticketReplyService->setMessage((string) \XF::phrase('vb_resourcetickets_resource_approved_reply', [
                'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                'resource_author' => $this->repo()->userBbCode($resource->User),
                'resource_link' => $this->repo()->resourceLink($resource)
            ]), false);
            $ticketReplyService->getTicket()->status_id = (int) \XF::options()->nftResolvedStatus;
            $ticketReplyService->getTicket()->prefix_id = (int) \XF::options()->versobitResourceTicketsAcceptedPrefixId;
            $ticketReplyService->save();

            if ($sendNotifications)
            {
                $ticketReplyService->sendNotifications();
            }
        });

        return true;
    }

    public function createForApprovedResource($resource, bool $sendNotifications = true)
    {
        $config = $this->repo()->validateRuntimeConfig(
            'create_approved_resource_ticket',
            (int) \XF::options()->versobitResourceTicketsAcceptedPrefixId,
            (int) \XF::options()->nftResolvedStatus
        );

        if (!$config)
        {
            return null;
        }

        $replyUser = \XF::visitor();
        $ticket = null;

        \XF::asVisitor($replyUser, function() use ($resource, $config, $sendNotifications, &$ticket)
        {
            $ticketCreateService = $this->app->service('NF\Tickets:Ticket\Creator', $config['category']);
            $this->prepareAutomatedService($ticketCreateService);
            $ticketCreateService->createForMember($resource->User);
            $ticketCreateService->setContent(
                (string) \XF::phrase('vb_resourcetickets_approved_resource_ticket_title', [
                    'resource_title' => $resource->title
                ]),
                (string) \XF::phrase('vb_resourcetickets_resource_approved_reply', [
                    'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                    'resource_author' => $this->repo()->userBbCode($resource->User),
                    'resource_link' => $this->repo()->resourceLink($resource)
                ]),
                false
            );
            $ticketCreateService->setStatus((int) \XF::options()->nftResolvedStatus);
            $ticketCreateService->setPrefix((int) \XF::options()->versobitResourceTicketsAcceptedPrefixId);
            $ticketCreateService->save();

            $ticket = $ticketCreateService->getTicket();
            $this->watchTicketForUser($ticket, $resource->User);

            if ($sendNotifications)
            {
                $ticketCreateService->sendNotifications();
            }

            $resource->fastUpdate('ticket_id', $ticket->ticket_id);
        });

        return $ticket;
    }

    public function replyResourceUpdateSubmitted($update, bool $sendNotifications = true): bool
    {
        if (!$update->Resource || !$update->Resource->Ticket)
        {
            return false;
        }

        $config = $this->repo()->validateRuntimeConfig(
            'reply_resource_update_submitted',
            (int) \XF::options()->versobitResourceTicketsAwaitingApprovalPrefixId,
            (int) \XF::options()->nfTicketsDefaultStatus
        );

        if (!$config)
        {
            return false;
        }

        \XF::asVisitor($update->Resource->User, function() use ($update, $sendNotifications)
        {
            $ticketReplyService = $this->app->service('NF\Tickets:Ticket\Replier', $update->Resource->Ticket);
            $this->prepareAutomatedService($ticketReplyService);
            $ticketReplyService->setMessage((string) \XF::phrase('vb_resourcetickets_resource_update_submitted_reply', [
                'resource_title' => $this->repo()->plainBbCode((string) $update->Resource->title),
                'resource_author' => $this->repo()->userBbCode($update->Resource->User),
                'resource_link' => $this->repo()->resourceLink($update->Resource),
                'update_title' => $this->repo()->plainBbCode((string) $update->title),
                'update_link' => $this->repo()->resourceUpdateLink($update)
            ]), false);
            $ticketReplyService->getTicket()->status_id = (int) \XF::options()->nfTicketsDefaultStatus;
            $ticketReplyService->getTicket()->prefix_id = (int) \XF::options()->versobitResourceTicketsAwaitingApprovalPrefixId;
            $ticketReplyService->save();

            if ($sendNotifications)
            {
                $ticketReplyService->sendNotifications();
            }
        });

        return true;
    }

    public function createForModeratedResourceUpdate($resource, $update, bool $sendNotifications = true)
    {
        $config = $this->repo()->validateRuntimeConfig(
            'create_moderated_resource_update_ticket',
            (int) \XF::options()->versobitResourceTicketsAwaitingApprovalPrefixId
        );

        if (!$config)
        {
            return null;
        }

        $ticket = null;

        \XF::asVisitor($resource->User, function() use ($resource, $update, $config, $sendNotifications, &$ticket)
        {
            $ticketCreateService = $this->app->service('NF\Tickets:Ticket\Creator', $config['category']);
            $this->prepareAutomatedService($ticketCreateService);
            $ticketCreateService->setContent(
                (string) \XF::phrase('vb_resourcetickets_new_resource_update_ticket_title', [
                    'resource_title' => $resource->title,
                    'update_title' => $update->title
                ]),
                (string) \XF::phrase('vb_resourcetickets_resource_update_submitted_reply', [
                    'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                    'resource_author' => $this->repo()->userBbCode($resource->User),
                    'resource_link' => $this->repo()->resourceLink($resource),
                    'update_title' => $this->repo()->plainBbCode((string) $update->title),
                    'update_link' => $this->repo()->resourceUpdateLink($update)
                ]),
                false
            );
            $ticketCreateService->setPrefix((int) \XF::options()->versobitResourceTicketsAwaitingApprovalPrefixId);
            $ticketCreateService->save();

            $ticket = $ticketCreateService->getTicket();
            $this->watchTicketForUser($ticket, $resource->User);

            if ($sendNotifications)
            {
                $ticketCreateService->sendNotifications();
            }

            $resource->fastUpdate('ticket_id', $ticket->ticket_id);
        });

        return $ticket;
    }

    public function replyResourceUpdateApproved($update, bool $sendNotifications = true): bool
    {
        if (!$update->Resource || !$update->Resource->Ticket)
        {
            return false;
        }

        $config = $this->repo()->validateRuntimeConfig(
            'reply_resource_update_approved',
            (int) \XF::options()->versobitResourceTicketsAcceptedPrefixId,
            (int) \XF::options()->nftResolvedStatus
        );

        if (!$config)
        {
            return false;
        }

        $replyUser = \XF::visitor();

        \XF::asVisitor($replyUser, function() use ($update, $sendNotifications)
        {
            $ticketReplyService = $this->app->service('NF\Tickets:Ticket\Replier', $update->Resource->Ticket);
            $this->prepareAutomatedService($ticketReplyService);
            $ticketReplyService->setMessage((string) \XF::phrase('vb_resourcetickets_resource_update_approved_reply', [
                'resource_title' => $this->repo()->plainBbCode((string) $update->Resource->title),
                'resource_author' => $this->repo()->userBbCode($update->Resource->User),
                'resource_link' => $this->repo()->resourceLink($update->Resource),
                'update_title' => $this->repo()->plainBbCode((string) $update->title),
                'update_link' => $this->repo()->resourceUpdateLink($update)
            ]), false);
            $ticketReplyService->getTicket()->status_id = (int) \XF::options()->nftResolvedStatus;
            $ticketReplyService->getTicket()->prefix_id = (int) \XF::options()->versobitResourceTicketsAcceptedPrefixId;
            $ticketReplyService->save();

            if ($sendNotifications)
            {
                $ticketReplyService->sendNotifications();
            }
        });

        return true;
    }

    public function createForApprovedResourceUpdate($update, bool $sendNotifications = true)
    {
        if (!$update->Resource)
        {
            return null;
        }

        $config = $this->repo()->validateRuntimeConfig(
            'create_approved_resource_update_ticket',
            (int) \XF::options()->versobitResourceTicketsAcceptedPrefixId,
            (int) \XF::options()->nftResolvedStatus
        );

        if (!$config)
        {
            return null;
        }

        $replyUser = \XF::visitor();
        $ticket = null;

        \XF::asVisitor($replyUser, function() use ($update, $config, $sendNotifications, &$ticket)
        {
            $ticketCreateService = $this->app->service('NF\Tickets:Ticket\Creator', $config['category']);
            $this->prepareAutomatedService($ticketCreateService);
            $ticketCreateService->createForMember($update->Resource->User);
            $ticketCreateService->setContent(
                (string) \XF::phrase('vb_resourcetickets_approved_resource_update_ticket_title', [
                    'resource_title' => $update->Resource->title,
                    'update_title' => $update->title
                ]),
                (string) \XF::phrase('vb_resourcetickets_resource_update_approved_reply', [
                    'resource_title' => $this->repo()->plainBbCode((string) $update->Resource->title),
                    'resource_author' => $this->repo()->userBbCode($update->Resource->User),
                    'resource_link' => $this->repo()->resourceLink($update->Resource),
                    'update_title' => $this->repo()->plainBbCode((string) $update->title),
                    'update_link' => $this->repo()->resourceUpdateLink($update)
                ]),
                false
            );
            $ticketCreateService->setStatus((int) \XF::options()->nftResolvedStatus);
            $ticketCreateService->setPrefix((int) \XF::options()->versobitResourceTicketsAcceptedPrefixId);
            $ticketCreateService->save();

            $ticket = $ticketCreateService->getTicket();
            $this->watchTicketForUser($ticket, $update->Resource->User);

            if ($sendNotifications)
            {
                $ticketCreateService->sendNotifications();
            }

            $update->Resource->fastUpdate('ticket_id', $ticket->ticket_id);
        });

        return $ticket;
    }

    public function createForReassignedResource($resource, $oldTicket, $newUser = null, bool $sendNotifications = true)
    {
        $config = $this->repo()->validateRuntimeConfig('create_reassigned_resource_ticket');

        if (!$config)
        {
            return null;
        }

        $replyUser = \XF::visitor();
        $newUser = $newUser ?: $resource->User;
        $ticket = null;

        \XF::asVisitor($replyUser, function() use ($resource, $oldTicket, $newUser, $config, $sendNotifications, &$ticket)
        {
            $ticketCreateService = $this->app->service('NF\Tickets:Ticket\Creator', $config['category']);
            $this->prepareAutomatedService($ticketCreateService);
            $ticketCreateService->createForMember($newUser);
            $ticketCreateService->setContent(
                (string) \XF::phrase('vb_resourcetickets_reassigned_resource_ticket_title', [
                    'resource_title' => $resource->title
                ]),
                (string) \XF::phrase('vb_resourcetickets_resource_reassigned_note', [
                    'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                    'resource_author' => $this->repo()->userBbCode($newUser),
                    'resource_link' => $this->repo()->resourceLink($resource),
                    'old_author' => $this->repo()->userBbCode($oldTicket->User),
                    'new_author' => $this->repo()->userBbCode($newUser)
                ]),
                false
            );
            $ticketCreateService->setStatus($oldTicket->status_id);
            $ticketCreateService->setPrefix($oldTicket->prefix_id);
            $ticketCreateService->save();

            $ticket = $ticketCreateService->getTicket();
            $this->watchTicketForUser($ticket, $newUser);

            if ($sendNotifications)
            {
                $ticketCreateService->sendNotifications();
            }

            $resource->fastUpdate('ticket_id', $ticket->ticket_id);
        });

        return $ticket;
    }

    public function closeReassignedOldTicket($resource, $oldTicket, $newUser = null, bool $sendNotifications = true): bool
    {
        $config = $this->repo()->validateRuntimeConfig(
            'close_reassigned_old_ticket',
            null,
            (int) \XF::options()->nftResolvedStatus
        );

        if (!$config)
        {
            return false;
        }

        $replyUser = \XF::visitor();
        $newUser = $newUser ?: $resource->User;

        \XF::asVisitor($replyUser, function() use ($resource, $oldTicket, $newUser, $sendNotifications)
        {
            $ticketReplyService = $this->app->service('NF\Tickets:Ticket\Replier', $oldTicket);
            $this->prepareAutomatedService($ticketReplyService);
            $ticketReplyService->setMessage((string) \XF::phrase('vb_resourcetickets_resource_reassigned_note', [
                'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                'resource_author' => $this->repo()->userBbCode($newUser),
                'resource_link' => $this->repo()->resourceLink($resource),
                'old_author' => $this->repo()->userBbCode($oldTicket->User),
                'new_author' => $this->repo()->userBbCode($newUser)
            ]), false);
            $ticketReplyService->getTicket()->status_id = (int) \XF::options()->nftResolvedStatus;
            $ticketReplyService->save();

            if ($sendNotifications)
            {
                $ticketReplyService->sendNotifications();
            }
        });

        return true;
    }

    protected function prepareAutomatedService($service): void
    {
        foreach (['setIsAutomated', 'setAutomated', 'setIsSystem', 'setSystem'] AS $method)
        {
            if (is_callable([$service, $method]))
            {
                try
                {
                    $service->{$method}(true);
                }
                catch (\Throwable $e) {}
            }
        }

        if (is_callable([$service, 'logIp']))
        {
            $service->logIp(false);
        }
    }

    protected function watchTicketForUser($ticket, $user): void
    {
        if (!$ticket || !$ticket->ticket_id || !$user || !$user->user_id)
        {
            return;
        }

        try
        {
            /** @var \NF\Tickets\Repository\TicketWatch $ticketWatchRepo */
            $ticketWatchRepo = \XF::repository('NF\Tickets:TicketWatch');
            $ticketWatchRepo->setWatchState($ticket, $user, 'watch', [
                'email_subscribe' => true
            ]);
        }
        catch (\Throwable $e)
        {
            \XF::logError('[VersoBit ResourceTickets] Failed to watch ticket ' . $ticket->ticket_id . ' for user ' . $user->user_id . ': ' . $e->getMessage(), false);
        }
    }

    protected function repo(): \VersoBit\ResourceTickets\Repository\ResourceTicket
    {
        return \XF::repository('VersoBit\ResourceTickets:ResourceTicket');
    }
}
