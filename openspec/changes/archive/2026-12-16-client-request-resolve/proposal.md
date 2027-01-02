# Client request resolve

## Why

Board conduction/PtTicket gives the organisation a "Zet op opgelost" button
on its own ticket. When its problem is solved, the client says so itself
instead of writing a reply and waiting for the desk to close the ticket.

## What changes

- A portal action `resolveRequest`, attached to rows of `clientRequests`
  while their status is `in_progress` or `awaiting_customer`.
- `POST /api/portal/requests/resolve` verifies portaliq's assertion (audience
  `client`). It finds the request and checks that it is a request of the
  caller's `clientId` and that it is open. It then moves the request through
  the declared ticket lifecycle: `resolve`, after `resume` for a request that
  waits for the customer. The client writes no field of the ticket. Anything
  else answers 404 (not the caller's) or 409 (not open), and a 404 counts for
  the brute-force throttle.
