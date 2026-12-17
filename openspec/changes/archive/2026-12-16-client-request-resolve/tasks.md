# Tasks: client-request-resolve

- [x] 1.1 `PortalTicketResolve::ACTION` on clientRequests rows in `in_progress` / `awaiting_customer`, in the client manifest.
- [x] 1.2 `PortalTicketResolution` checks ownership and status, then transitions (`resume` + `resolve`, or `resolve` alone).
- [x] 1.3 `PortalTicketResolveController` + route `portalTicketResolve#resolve`: assertion, audience, throttle, refusals.
- [x] 1.4 PHPUnit for the service and the manifest; golden re-recorded.
- [x] 2.1 portaliq: the action as the ticket page's head button (board PtTicket). Done in portaliq main: portaliq draws `resolveRequest` as the ticket page's head button (`recordHeads` in lib/Settings/sites/mijn-conduction.json and mijn-commonground.json, "Zet op opgelost").
