# A client's portal reply hands a waiting ticket back to the handler

## Why

Portaliq's client support contract (REQ-CSP-002, scenario "Reply with a log file") says that once
the client replies to a ticket that waits on them, the ticket no longer waits on them. The older
customer-portal route (`PortalRequestService::withReply`) moves such a ticket from
`awaiting_customer` to `in_progress`, but the portal contribution's reply form
(`PortalTicketReply`, the one portaliq shows) only files an interaction and leaves the ticket
waiting. The portal then keeps showing "Wacht op jou" and the clock stays paused.

## What changes

- A new listener, `TicketClientReplyListener`, reacts to the creation of an inbound portal
  interaction with a `parentTicket`. It defers the work (ADR-078, gate 61); the deferred work moves
  the parent from `awaiting_customer` to `in_progress`, the lifecycle's `resume` transition.
- It only does so when the reply's `client` equals the ticket's `client`, so a reply naming
  another organisation's ticket changes nothing.
- Any other status is left alone.

## Impact

`lib/Listener/TicketClientReplyListener.php` and its deferred work `lib/Service/Support/TicketClientReplyWork.php` (new), their registration in
`TicketHandlingListenerRegistrar` and `DeferredHandlers`. Story: ConductionNL/pipelinq#6069.
