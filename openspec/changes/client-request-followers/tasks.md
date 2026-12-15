# Tasks: client-request-followers

- [x] 1.1 ticket properties `followers` (contact UUIDs) and `followerNames` (hidden from forms), register.d fragment, ticket 1.24.0.
- [x] 1.2 `TicketFollowerNamesListener` on ObjectCreating/UpdatingEvent writes the names of the reporter and the followers of the ticket's own client. It writes nothing when the names are unchanged.
- [x] 1.3 `clientRequests` projects `followerNames` and shows it in the ticket card as "Volgers". `followers` and `contact` stay back.
- [x] 1.4 PHPUnit for the listener and the projection (golden re-recorded).
