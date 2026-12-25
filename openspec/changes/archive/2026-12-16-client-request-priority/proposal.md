# Client request priority

## Why

Board conduction/PtTickets (and PtTicket's Details card) shows the organisation
the priority of each of its tickets. That priority sets the response and
resolution time in its SLA ("Oplossing P1 < 8 uur"), so the organisation needs
to see it to read its own agreement. The `clientRequests` collection drops
`priority` today, together with the real back-office fields, because
portal-projected-collections started from a minimal whitelist and never decided
on priority.

## What changes

- `clientRequests` projects `priority` and shows it as a column and in the
  ticket card, in the organisation's words (Laag, Normaal, Hoog, Urgent).
- Only `clientRequests`. Complaints, residents' own requests and questions keep
  priority back, and no client action may write it.
- `assignee`, `pipeline`, `stage`, `contact` and `notes` stay back, as before.

## Why this is safe to show

Priority is a value from a fixed set (low, normal, high, urgent). It names no
person and holds no internal note. The organisation agrees it with the support
desk in the SLA, and the desk tells the organisation the priority anyway when it
gives a response time. The scope does not change: a client still reads only the
tickets of its own `clientId`.
