# Tasks: client-request-first-response

- [x] 1.1 ticket property `firstResponseAt` (register.d fragment, ticket 1.22.0, hidden from forms).
- [x] 1.2 `TicketFirstResponseListener` on ObjectCreatedEvent queues the parent ticket for the first outbound portal reply; the deferred work writes `firstResponseAt` only when the parent has none (at-least-once safe).
- [x] 1.3 PHPUnit for the listener.
- [x] 2.1 Project `firstResponseAt` on `clientRequests` (card row "Eerste antwoord", fieldConfigs format date, portaliq field-config-date-format).
- [ ] 2.3 The month figure in portaliq (Eerste antwoord deze maand).
- [x] 2.2 Mark the SLA `firstResponse` target met from the same moment.
  > `MarksFirstResponseMet` (lib/Service/Sla), applied by `SlaObjectUpdatedListener` before the
  > target evaluation: an open firstResponse target is met at `firstResponseAt` when the answer
  > is not past its `dueAt`; met/breached targets and other kinds are left alone. Stamping
  > `firstResponseAt` is itself a ticket update, so the SLA re-evaluation follows it.
  > PHPUnit: three tests in `SlaObjectUpdatedListenerTest`, mutation-checked.
