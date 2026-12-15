# Tasks: client-request-agreement

- [x] 1.1 ticket property `agreement` (register.d fragment, ticket 1.21.0, hidden from forms).
- [x] 1.2 `TicketAgreementListener` on ObjectCreating/UpdatingEvent writes the summary from `slaStatus`, nothing when unchanged.
- [x] 1.3 `clientRequests` projects `agreement`; `slaStatus` stays back.
- [x] 1.4 PHPUnit for the listener and the projection.
- [ ] 2.1 portaliq draws the 'Afspraak' card and the list bar from `agreement` (separate change in portaliq).
