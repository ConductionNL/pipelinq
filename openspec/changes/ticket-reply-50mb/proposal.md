# A ticket reply takes a file of up to 50 MB

## Why

Portaliq's client support contract (REQ-CSP-002) lets a client reply to a ticket with a file of up
to 50 MB, so a full log file goes in one reply. The reply form allowed 20 MB, the limit of a new
request's attachments.

## What changes

- The `replyToRequest` action's `attachmentIds` field takes one file of up to 50 MB, the most
  portaliq's file policy accepts.
- A new request's attachments keep 20 MB per file.

## Impact

`lib/Portal/PortalTicketReply.php` only. Story: ConductionNL/pipelinq#5849.
