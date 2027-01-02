# Tasks: client-request-satisfaction

- [x] 1.1 ticket property `satisfaction` (register.d fragment, ticket 1.23.0, hidden from forms).
- [x] 1.2 `TicketSatisfactionListener` on ObjectCreatedEvent of a surveyResponse with averageRating 1-5 and linkedEntityId; deferred write when it differs.
- [x] 1.3 `clientRequests` projects `satisfaction`.
- [x] 1.4 PHPUnit for the listener; golden re-recorded.
- [x] 2.1 portaliq "Deze maand" Tevredenheid (a mean over the rows). Done in portaliq main: portaliq "Deze maand" shows Tevredenheid as a `mean` over `satisfaction` (lib/Settings/sites/mijn-conduction.json).
