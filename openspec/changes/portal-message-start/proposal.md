# Proposal: portal-message-start

## Why

Board conduction/PtMessages puts "Nieuw bericht" over the client's messages. A client could answer a
message (REQ-CMP-003) but could not start a conversation, so the only way to reach their team at
Conduction outside a ticket was e-mail.

## What changes

- `POST /api/portal/messages` writes a client's new message as an inbound portal interaction on the
  client signed into portaliq's assertion, in the client's own organisation, read by its writer,
  opening a conversation of its own, with up to five files.
- The client contribution declares it as the endpoint action `sendMessage` (subject, text, files).

## Not in this change

- portaliq: the "Nieuw bericht" button on the split inbox that opens this action's form, in a portaliq
  PR of its own.
