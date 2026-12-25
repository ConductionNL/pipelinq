# Proposal: organisation-ticket-timeline

## Summary

A client opens one of their organisation's tickets in the client portal and
reads its status timeline there (board conduction/PtTicket, side card
'Tijdlijn'): every status the ticket took, with the moment.

## Motivation

Lane env-portal-tickets-r3 (pixel round 3, Mijn Conduction and Mijn
commonground.nu). A ticket kept no history of its statuses, so there was
nothing to draw. The ticket's audit trail holds who changed what, which must
not reach the client; the `clientRequests` projection deliberately keeps
`assignee`, `priority`, `notes` and the other back-office fields out.

## What changes

- A ticket records each status it takes in a new property `statusChanges`
  (a list of `{status, at}`, no actor), written by `TicketStatusChangesListener`
  on the save itself (creating and updating events): in memory, no reads, so
  every writer is covered. An entry is added only when the status differs from
  the last recorded one. Schema fragment: ticket 1.18.0 -> 1.19.0, additive,
  hidden from forms like `phoneE164`.
- `clientRequests` declares a `timeline` provider, `requestTimeline`
  (`RequestConversation::timeline()`): the request's `statusChanges` as
  portaliq timeline entries `{id, occurredAt, message}`, the message being the
  status words the client reads. The portal calls it only after it proved the
  request is the subject's. `statusChanges` itself stays out of the projected
  fields.

## Out of scope

Priority and handler on the ticket (board 'Details' rows): they widen the
client projection and need their own recorded decision. Tickets created before
this change have no history until their next status change.
