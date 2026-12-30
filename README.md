\[VersoBit\] Resource Tickets
=============================

Description
-----------
Automatically creates/replies to tickets on new resource/resource update submissions respectively.

Requirements
------------

- PHP 8.0.0+
- XenForo 2.2.8 Patch 1+
- XFRM 2.1.6+
- NixFifty Tickets 2.0.7+

Optional integrations
---------------------

### \[VersoBit\] XFRM CTI File Validation

When `VersoBit/XFRMCTIFileValidation` is active, Resource Tickets will attempt to attach the latest CTI validation details to the resource ticket as a normal ticket message. If the CTI add-on is absent, inactive, has no validation for the submitted resource/version, or its API is unavailable, ticket creation continues unchanged.

Preferred CTI API contract:

- Repository identifier: `VersoBit\XFRMCTIFileValidation:Validation`
- Fetch methods: `getLatestValidationByResourceVersionId(int $resourceVersionId)` and/or `getLatestValidationByResource($resource)`
- Formatting method: `formatTicketBbCodeForValidation($validation)` or `getTicketBbCodeForValidation($validation)`

Formatter output should contain a short status summary and the full readable `textOutput` inside a `[CODE]...[/CODE]` block. That code block should match the CTI Tool GUI output so submitters see the same result they can reproduce locally.

Resource Tickets also supports direct formatted methods such as `getLatestTicketBbCodeForResourceVersionId(int $resourceVersionId)` or `getLatestTicketBbCodeForResource($resource)`. Staff-formatted method names are supported as fallback for older CTI add-on builds. If no CTI formatter is available, it falls back to validation fields/JSON keys named `status`, `summary`, and `textOutput`/`text_output` and renders the readable output inside a `[CODE]...[/CODE]` block.

Resource Tickets reads CTI validation after XFRM's resource/update save returns and before the NF/Tickets message is saved. If the CTI add-on persists validation from its own XFRM service extension, its extension order must make that validation available before Resource Tickets builds the ticket message.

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
