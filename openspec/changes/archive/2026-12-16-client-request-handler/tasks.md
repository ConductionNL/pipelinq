# Tasks: client-request-handler

- [x] 1.1 ticket property `handlerName` (register.d fragment, ticket 1.20.0, hidden from forms).
- [x] 1.2 `TicketHandlerNameListener` on ObjectCreating/UpdatingEvent writes the first name. It writes nothing when the name is unchanged, and writes '' for no assignee, an agent or a display name equal to the uid.
- [x] 1.3 `clientRequests` projects `handlerName` and shows it in the ticket card. `assignee` stays back.
- [x] 1.4 PHPUnit for the listener and the projection.
