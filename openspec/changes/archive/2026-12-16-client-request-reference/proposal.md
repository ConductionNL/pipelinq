# Client request reference

## Why

Board conduction/PtTicket's Details card opens with the ticket number
("Nummer", T-2026-0871). The organisation quotes that number when it calls or
mails about the ticket. A ticket already keeps it in `reference`, but
`clientRequests` does not project it, so the portal card cannot show it.

## What changes

- `clientRequests` projects `reference` and shows it first in the ticket card,
  labelled "Nummer".
- No new property and no schema change: `reference` is the ticket's own
  existing field. A ticket without a reference shows no number.
