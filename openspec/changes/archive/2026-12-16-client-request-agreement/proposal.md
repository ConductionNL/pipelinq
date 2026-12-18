# Client request agreement

## Why

Board conduction/PtTicket has an 'Afspraak' card: the agreed term ("oplossing
binnen 2 dagen"), a bar for how far it has run, and "gepauzeerd" while the
ticket waits on the customer. Board conduction/PtTickets draws the same bar per
row. The ticket's `slaStatus` holds this, but also the policy id, breach event
ids and the escalation level, which are back-office internals. `clientRequests`
keeps `slaStatus` back.

## What changes

- A ticket keeps `agreement`: {kind, duration, progress, paused, state} of the
  target that answers the customer (resolution, then first response, then
  acknowledgement, the order of `SlaTerm`), written by `TicketAgreementListener`
  in memory on every save. Empty without a policy or a dated target.
- `clientRequests` projects `agreement`. `slaStatus` stays back.

## Trade-off

The summary is stored, so it is as fresh as the last save. The SLA sweeper
saves every tracked ticket when it re-evaluates it (through `saveObject`, so
the listener runs), which is the same freshness the back office sees.
