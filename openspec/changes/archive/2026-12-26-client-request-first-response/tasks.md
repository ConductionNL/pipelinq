# Tasks: client-request-first-response

- [x] 1.1 ticket property `firstResponseAt` (register.d fragment, ticket 1.22.0, hidden from forms).
- [x] 1.2 `TicketFirstResponseListener` on ObjectCreatedEvent queues the parent ticket for the first outbound portal reply; the deferred work writes `firstResponseAt` only when the parent has none (at-least-once safe).
- [x] 1.3 PHPUnit for the listener.
- [x] 2.1 Project `firstResponseAt` on `clientRequests` (card row "Eerste antwoord", fieldConfigs format date, portaliq field-config-date-format).
- [x] 2.3 The month figure in portaliq (Eerste antwoord deze maand): mijn-conduction.json declares `replyTime` and `onTime` from `firstResponseAt`.
- [x] 2.2 Mark the SLA `firstResponse` target met from the same moment: `SlaObjectUpdatedListener::applyFirstResponse`, judged at the answer's moment (a late answer stays breached); PHPUnit in SlaObjectUpdatedListenerTest.
