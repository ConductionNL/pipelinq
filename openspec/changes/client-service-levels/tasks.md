# Tasks

- [x] 0. OpenSpec change: proposal, spec delta, plan.json.
- [x] 1. `ClientServiceLevels` service: the month's averages per target kind over the client's own request tickets (`firstResponseAt` and `resolvedAt` against `occurredAt`), with the target from the ticket's SLA policy.
- [ ] 2. `clientServiceLevels` collection in `PortalClientCollections`, scoped on `clientId`, backed by a provider method on `PortalContributionProvider` that delegates to the service.
- [x] 3. PHPUnit: `ClientServiceLevelsTest` for the three scenarios (averages and margin, another client's tickets ignored, nothing measured).
- [ ] 4. Comment ConductionNL/portaliq#5104 when merged, so task 4 can use the collection.
