# Tasks: client-request-relations

- [ ] 1.1 ticket property `environment` (stackiq environment uuid, cross-app reference) and `relations` (hidden from forms), register.d fragment, ticket version above every open ticket fragment.
- [ ] 1.2 A listener writes `relations` on every ticket save: environment (app + version, host) and agreement (contract name, service-level reference), only objects of the ticket's own client, no uuids.
- [ ] 1.3 `clientRequests` projects `relations` with label "Hoort bij"; `environment` and `contract` stay back.
- [ ] 1.4 PHPUnit for the listener and the projection (golden re-recorded).
- [ ] 2.1 portaliq: generic link-row render for `relations`, kind to in-site route in the site JSON; a "Hoort bij" card under the timeline on mijn-conduction (board conduction/PtTicket) and mijn-commonground.
