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
            $ticketCreateService->createForMember($resource->User);
            $ticketCreateService->setContent(
                $this->repo()->phraseText('vb_resourcetickets_new_resource_ticket_title', [
                    'resource_title' => $this->repo()->textForDisplay((string) $resource->title)
                ]),
                $this->repo()->phraseText('vb_resourcetickets_new_resource_ticket_body', [
                    'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                    'resource_author' => $this->repo()->userBbCode($resource->User),
                    'resource_link' => $this->repo()->resourceBbCodeLink($resource)
                ]),
                false
            );
            $ticketCreateService->setPrefix((int) \XF::options()->versobitResourceTicketsAwaitingApprovalPrefixId);
            $ticketCreateService->save();

            $ticket = $ticketCreateService->getTicket();
            $this->normalizeCreatedTicketMessageInfo($ticket, $ticketCreateService->getMessage());
            $this->createCtiValidationTicketMessage($ticket, $resource);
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
            $ticketReplyService->setMessage($this->repo()->phraseText('vb_resourcetickets_resource_approved_reply', [
                'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                'resource_author' => $this->repo()->userBbCode($resource->User),
                'resource_link' => $this->repo()->resourceBbCodeLink($resource)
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
                $this->repo()->phraseText('vb_resourcetickets_approved_resource_ticket_title', [
                    'resource_title' => $this->repo()->textForDisplay((string) $resource->title)
                ]),
                $this->repo()->phraseText('vb_resourcetickets_resource_approved_reply', [
                    'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                    'resource_author' => $this->repo()->userBbCode($resource->User),
                    'resource_link' => $this->repo()->resourceBbCodeLink($resource)
                ]),
                false
            );
            $ticketCreateService->setStatus((int) \XF::options()->nftResolvedStatus);
            $ticketCreateService->setPrefix((int) \XF::options()->versobitResourceTicketsAcceptedPrefixId);
            $ticketCreateService->save();

            $ticket = $ticketCreateService->getTicket();
            $this->normalizeCreatedTicketMessageInfo($ticket, $ticketCreateService->getMessage());
            $this->createCtiValidationTicketMessage($ticket, $resource);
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
            $ticketReplyService->setMessage($this->repo()->phraseText('vb_resourcetickets_resource_update_submitted_reply', [
                'resource_title' => $this->repo()->plainBbCode((string) $update->Resource->title),
                'resource_author' => $this->repo()->userBbCode($update->Resource->User),
                'resource_link' => $this->repo()->resourceBbCodeLink($update->Resource),
                'update_title' => $this->repo()->plainBbCode((string) $update->title),
                'update_link' => $this->repo()->resourceUpdateBbCodeLink($update)
            ]), false);
            $ticketReplyService->getTicket()->status_id = (int) \XF::options()->nfTicketsDefaultStatus;
            $ticketReplyService->getTicket()->prefix_id = (int) \XF::options()->versobitResourceTicketsAwaitingApprovalPrefixId;
            $ticketReplyService->save();
            $this->createCtiValidationTicketMessage($update->Resource->Ticket, $update->Resource, $update);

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
            $ticketCreateService->createForMember($resource->User);
            $ticketCreateService->setContent(
                $this->repo()->phraseText('vb_resourcetickets_new_resource_update_ticket_title', [
                    'resource_title' => $this->repo()->textForDisplay((string) $resource->title),
                    'update_title' => $this->repo()->textForDisplay((string) $update->title)
                ]),
                $this->repo()->phraseText('vb_resourcetickets_resource_update_submitted_reply', [
                    'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                    'resource_author' => $this->repo()->userBbCode($resource->User),
                    'resource_link' => $this->repo()->resourceBbCodeLink($resource),
                    'update_title' => $this->repo()->plainBbCode((string) $update->title),
                    'update_link' => $this->repo()->resourceUpdateBbCodeLink($update)
                ]),
                false
            );
            $ticketCreateService->setPrefix((int) \XF::options()->versobitResourceTicketsAwaitingApprovalPrefixId);
            $ticketCreateService->save();

            $ticket = $ticketCreateService->getTicket();
            $this->normalizeCreatedTicketMessageInfo($ticket, $ticketCreateService->getMessage());
            $this->createCtiValidationTicketMessage($ticket, $resource, $update);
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
            $ticketReplyService->setMessage($this->repo()->phraseText('vb_resourcetickets_resource_update_approved_reply', [
                'resource_title' => $this->repo()->plainBbCode((string) $update->Resource->title),
                'resource_author' => $this->repo()->userBbCode($update->Resource->User),
                'resource_link' => $this->repo()->resourceBbCodeLink($update->Resource),
                'update_title' => $this->repo()->plainBbCode((string) $update->title),
                'update_link' => $this->repo()->resourceUpdateBbCodeLink($update)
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
                $this->repo()->phraseText('vb_resourcetickets_approved_resource_update_ticket_title', [
                    'resource_title' => $this->repo()->textForDisplay((string) $update->Resource->title),
                    'update_title' => $this->repo()->textForDisplay((string) $update->title)
                ]),
                $this->repo()->phraseText('vb_resourcetickets_resource_update_approved_reply', [
                    'resource_title' => $this->repo()->plainBbCode((string) $update->Resource->title),
                    'resource_author' => $this->repo()->userBbCode($update->Resource->User),
                    'resource_link' => $this->repo()->resourceBbCodeLink($update->Resource),
                    'update_title' => $this->repo()->plainBbCode((string) $update->title),
                    'update_link' => $this->repo()->resourceUpdateBbCodeLink($update)
                ]),
                false
            );
            $ticketCreateService->setStatus((int) \XF::options()->nftResolvedStatus);
            $ticketCreateService->setPrefix((int) \XF::options()->versobitResourceTicketsAcceptedPrefixId);
            $ticketCreateService->save();

            $ticket = $ticketCreateService->getTicket();
            $this->normalizeCreatedTicketMessageInfo($ticket, $ticketCreateService->getMessage());
            $this->createCtiValidationTicketMessage($ticket, $update->Resource, $update);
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
                $this->repo()->phraseText('vb_resourcetickets_reassigned_resource_ticket_title', [
                    'resource_title' => $this->repo()->textForDisplay((string) $resource->title)
                ]),
                $this->repo()->phraseText('vb_resourcetickets_resource_reassigned_note', [
                    'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                    'resource_author' => $this->repo()->userBbCode($newUser),
                    'resource_link' => $this->repo()->resourceBbCodeLink($resource),
                    'old_author' => $this->repo()->userBbCode($oldTicket->User),
                    'new_author' => $this->repo()->userBbCode($newUser)
                ]),
                false
            );
            $ticketCreateService->setStatus($oldTicket->status_id);
            $ticketCreateService->setPrefix($oldTicket->prefix_id);
            $ticketCreateService->save();

            $ticket = $ticketCreateService->getTicket();
            $this->normalizeCreatedTicketMessageInfo($ticket, $ticketCreateService->getMessage());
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
            $ticketReplyService->setMessage($this->repo()->phraseText('vb_resourcetickets_resource_reassigned_note', [
                'resource_title' => $this->repo()->plainBbCode((string) $resource->title),
                'resource_author' => $this->repo()->userBbCode($newUser),
                'resource_link' => $this->repo()->resourceBbCodeLink($resource),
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

    protected function normalizeCreatedTicketMessageInfo($ticket, $message): void
    {
        if (!$ticket || !$ticket->ticket_id || !$message || !$message->message_id)
        {
            return;
        }

        $messageDate = (int) $message->message_date;
        if (!$messageDate)
        {
            $messageDate = (int) $ticket->start_date ?: \XF::$time;
            $message->fastUpdate('message_date', $messageDate);
        }

        $messageUserId = (int) $message->user_id ?: (int) $ticket->user_id;
        $messageUsername = (string) $message->username ?: (string) $ticket->username;

        $updates = [
            'first_message_date' => $messageDate,
            'last_message_date' => $messageDate,
            'last_message_user_id' => $messageUserId,
            'last_message_username' => $messageUsername,
            'starter_username' => $messageUsername
        ];

        if (!(int) $ticket->start_date)
        {
            $updates['start_date'] = $messageDate;
        }

        $ticket->fastUpdate($updates);
    }

    protected function createCtiValidationTicketMessage($ticket, $resource, $update = null): bool
    {
        $ctiValidationBbCode = $this->ctiValidationService()->getSubmissionBbCode($resource, $update);
        if ($ctiValidationBbCode === '')
        {
            return false;
        }

        try
        {
            $ticketReplyService = $this->app->service('NF\Tickets:Ticket\Replier', $ticket);
            $this->prepareAutomatedService($ticketReplyService);

            if (is_callable([$ticketReplyService, 'setGuestUser']))
            {
                $ticketReplyService->setGuestUser('CTI File Validator', '');
            }

            $ticketReplyService->setMessage($ctiValidationBbCode, false);
            $ticketReplyService->save();

            return true;
        }
        catch (\Throwable $e)
        {
            \XF::logError('[VersoBit ResourceTickets] Failed to attach CTI validation details to ticket: ' . $e->getMessage(), false);

            return false;
        }
    }

    protected function ctiValidationService(): \VersoBit\ResourceTickets\Service\ResourceTicket\CtiValidation
    {
        return $this->app->service('VersoBit\ResourceTickets:ResourceTicket\CtiValidation');
    }

    protected function repo(): \VersoBit\ResourceTickets\Repository\ResourceTicket
    {
        return \XF::repository('VersoBit\ResourceTickets:ResourceTicket');
    }
}
