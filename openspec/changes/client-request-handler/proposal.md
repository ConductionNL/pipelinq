# Client request handler

## Why

Board conduction/PtTicket's Details card names the person who handles the
ticket ("Behandelaar"). `clientRequests` keeps `assignee` back on purpose,
because it is a Nextcloud user id, an internal identifier. The organisation
only needs a name to address in its reply.

## What changes

- A ticket keeps `handlerName`: the first word of the assignee's display name,
  written by `TicketHandlerNameListener` in memory on every save. It is empty
  when the ticket has no assignee, when the assignee is not a Nextcloud user
  (an agent), and when the display name is the user id itself.
- `clientRequests` projects `handlerName` and shows it in the ticket card.
  `assignee` stays back.

## Trade-off

The name is stored on the ticket, so a display name changed later shows on the
ticket's next save, not at once. In return the portal read does no user lookup
per row, and the reader sees only what was meant to leave the server.
