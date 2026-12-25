# Tasks: client-request-agreement

- [x] 1.1 ticket property `agreement` (register.d fragment, ticket 1.21.0, hidden from forms).
- [x] 1.2 `TicketAgreementListener` on ObjectCreating/UpdatingEvent writes the summary from `slaStatus`, nothing when unchanged.
- [x] 1.3 `clientRequests` projects `agreement` (column Afspraak, render `meter`, and the ticket card); `slaStatus` stays back.
- [x] 1.4 PHPUnit for the listener and the projection.
- [x] 2.1 portaliq draws render `meter` (portaliq meter-render); until it lands an older portaliq reads the column as text. Done in portaliq main: portaliq renders `meter` (portaliq change meter-render, archived 2026-12-15; `MeterValue.vue`, `meter` in CollectionColumnsNormaliser::RENDER_KINDS).
