# Tasks: loyalty-report-template

- [x] 1.1 Write the OpenSpec change (proposal with the ledger design point, spec delta with the story's scenarios, tasks).
- [x] 2.1 Add `programmeId` to `pointsLedgerEntry`, written by PointsLedgerService.
- [x] 2.1b A repair step that fills `programmeId` on existing entries from their account.
- [x] 2.2 Define the template `loyalty` (parameter programmeId; account and ledger sections), with a structure test (tests/Unit/Settings/LoyaltyReportTemplateTest.php), as a seed object in pipelinq's register configuration, with a register version bump and changelog line.
- [x] 3.1 Parity test: the old LoyaltyReportingService against the template on one fixture.
- [ ] 4.1 Point the kpis, liability and tiers routes and the screen at the engine's render; exports and schedules are the engine's.
- [x] 4.2 Expiry forecast and programme cost: a follow-up story for what the engine cannot express yet (ConductionNL/pipelinq#6695).
- [ ] 5.1 Remove the old service code, routes and tests that the engine replaces.
