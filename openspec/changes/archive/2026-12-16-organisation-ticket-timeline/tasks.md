# Tasks: organisation-ticket-timeline

- [x] T1 Schema fragment: ticket `statusChanges` (list of `{status, at}`), ticket 1.18.0 -> 1.19.0.
- [x] T2 `TicketStatusChangesListener` on creating and updating: append `{status, at}` when the status differs from the last entry.
- [x] T3 `RequestConversation::timeline()` and the `clientRequests.timeline` provider `requestTimeline`.
- [x] T4 Unit tests: TicketStatusChangesListenerTest, RequestConversationTest, PortalContributionProviderTest, golden re-recorded.
