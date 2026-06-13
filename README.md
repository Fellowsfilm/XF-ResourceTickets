\[VersoBit\] Resource Tickets
=============================

Description
-----------
Automatically creates/replies to tickets on new resource/resource update submissions respectively.

Requirements
------------

- PHP 8.1.0+
- XenForo 2.2.8 Patch 1+
- XFRM 2.1.6+
- NixFifty Tickets 2.0.7+

Options
-------

#### \[VersoBit\] Resource Tickets

| Name | Description |
|---|---|
| Ticket 'Accepted' Prefix | The prefix to be set to tickets associated with approved resources/resource updates. |
| Ticket 'Awaiting Approval' Prefix | The prefix to be set to tickets associated with resources/resource updates awaiting approval. |
| Ticket Category | The tickets category to post new tickets to on resource/resource update submission. |

Repair tooling
--------------

Report resource-ticket linkage issues without changing data:

```
php cmd.php versobit-resource-tickets:reconcile
```

Apply supported repairs:

```
php cmd.php versobit-resource-tickets:reconcile --repair
```

Repair mode clears links to missing tickets, clears ticket links from deleted resources, removes duplicate resource links while preserving the lowest resource ID, corrects accepted visible-resource ticket status/prefix drift, and creates missing tickets for visible resources without notifications. Add `--notify` if repaired missing-ticket creation should send ticket notifications.

Uninstall behavior
------------------

Uninstall removes the `xf_rm_resource.ticket_id` column and its resource-ticket associations. Run the reconciliation command before uninstalling if you need a current report of production links.
