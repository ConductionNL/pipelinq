# Tasks: client-request-relations

- [x] 1.1 ticket property `environment` (stackiq environment uuid, cross-app reference) and `relations` (hidden from forms), register.d fragment, ticket version above every open ticket fragment.
- [x] 1.2 `TicketRelationsListener` writes `relations` on every ticket save: environment (app + version, host), only an environment of the ticket's own client, no uuids.
- [ ] 1.2b The agreement entry (shillinq contract name), once shillinq's contract name and customer fields are confirmed.
- [x] 1.3 `clientRequests` projects `relations` with label "Hoort bij"; `environment` and `contract` stay back.
- [x] 1.4 PHPUnit for the listener and the projection (golden re-recorded).
- [ ] 2.1 portaliq: generic link-row render for `relations`, kind to in-site route in the site JSON; a "Hoort bij" card under the timeline on mijn-conduction (board conduction/PtTicket) and mijn-commonground.
