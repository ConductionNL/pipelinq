# Tasks

- [x] 0. OpenSpec change: proposal, spec delta, plan.json.
- [x] 1. `ClientServiceLevels` service: the month's averages per target kind over the client's own request tickets (`firstResponseAt` and `resolvedAt` against `occurredAt`), with the target from the ticket's SLA policy.
- [x] 2. A `serviceLevels` block on the `clientOrganisation` collection in `PortalClientCollections` (scoped `id` = `clientId`), backed by the provider method `clientServiceLevels` on `PortalContributionProvider` that delegates to the service.
- [x] 3. PHPUnit: `ClientServiceLevelsTest` for the three scenarios (averages and margin, another client's tickets ignored, nothing measured).
- [ ] 4. Comment ConductionNL/portaliq#5104 when merged, so task 4 can read the `serviceLevels` block (portaliq needs a reader for it, like its `itemList` reader, with rows `{kind, label, month, target, average, measured, margin}`).
