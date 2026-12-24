# Client request first response

## Why

Board conduction/PtTickets draws "Eerste antwoord" in its month figures: how
fast the organisation answered its customer's tickets. pipelinq has no measured
source for it. The SLA engine leaves the `firstResponse` target to
"application-level transitions" (SlaObjectUpdatedListener::applyResolution),
and nothing writes one, so the figure cannot be drawn from `slaStatus` either.

## What changes

- A ticket keeps `firstResponseAt`: the moment the first outbound portal
  interaction (`ticketType` interaction, `channel` portal, `direction` not
  inbound) with `parentTicket` = the ticket was created. It is written once by
  `TicketFirstResponseListener`, deferred after the reply's save, and never
  moved by a later reply.
- The value holds no actor and no message text, so it can be projected to the
  client collection later without widening what leaves the server.

- The SLA policy's open `firstResponse` target is marked met at `firstResponseAt` when the
  answer came before its due moment (task 2.2, added to this change).

## Not in this change

- Projecting `firstResponseAt` on `clientRequests` and the portal's month
  figure (portaliq blockNotes counts) follow in their own changes.
