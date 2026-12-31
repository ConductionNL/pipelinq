# Loyalty report as an engine template

## Why
Pipelinq computes the loyalty programme report in its own code: `LoyaltyReportingService` (718 lines) and `LoyaltyReportingController` behind four routes under `/api/loyalty/reporting/{programmeId}/` (kpis, liability, tiers, expiry-forecast). OpenRegister's report engine already computes, exports and schedules report templates with the caller's read rights, and now has run-time parameters, arithmetic between metrics and forecasts. Keeping a second report path in the app means two places to fix and no exports or schedules for this report. Procedures are configuration, so the report becomes a template `loyalty` that pipelinq ships and the engine renders (story ConductionNL/pipelinq#5660, the same move pos-staff-sales made).

## What changes
- Pipelinq's register configuration ships a report template `loyalty` with one required run-time parameter `programmeId` (string), bound into the data source and the ledger section with `{"$param": "programmeId"}`. The `from`..`to` window is the engine's render period.
- Sections over `customerLoyaltyAccount`, filtered to the programme:
  - `activeAccounts`: COUNT where `status` is `active`.
  - `tierDistribution`: COUNT grouped by `currentTierId` (the old `unassigned` bucket is the engine's empty group).
  - `outstandingPoints`: SUM of `currentBalance` over accounts with a positive balance.
- Sections over `pointsLedgerEntry` in the `from`..`to` window on `timestamp`: SUM of `count` for `credit` (pointsIssued), and of the absolute `count` for `debit` (pointsRedeemed) and `expiry` (pointsExpired); breakage and redemption rate as engine expressions (expired / issued x 100 and redeemed / issued x 100, two decimals, 0 when nothing was issued).
- `estimatedLiability` is outstandingPoints x the programme's `pointValue` (default 0.01, as today). The engine has no way to multiply a figure by a run-time parameter, so the route reads the point value from the programme and does that one multiplication; it is not a report computation of its own.
- The kpis, liability and tiers routes answer from the engine's json render; exports and schedules are the engine's (`POST /api/reports/generate` with `templateId` `loyalty`). The PHP fallback paths are removed: the engine refuses a render it cannot run instead of guessing.
- A parity test runs the old service and the template over one fixture and compares every figure.

## Open design point: ledger entries do not carry the programme
`pointsLedgerEntry` has `accountId` and `customerId` but no `programmeId`. The old code reads every account of the programme and then each account's history, so a single-schema data source cannot filter ledger entries to one programme. Two ways forward:
1. Add `programmeId` to `pointsLedgerEntry` (written by `PointsLedgerService` on every credit, debit and expiry, with a repair step that fills it on existing entries from their account). The ledger sections then filter on it directly. This change takes this option: it is a small schema addition and keeps the report pure configuration.
2. Filter through the relation (`accountId` -> `customerLoyaltyAccount.programmeId`) once the engine supports relation filters in a data source; that is engine work under openregister's report-engine epic.

## Differences from the old report
- The engine's period applies to the object's creation time. A ledger entry is created at the moment its `timestamp` records, so the window counts the same entries; an entry imported later with an older timestamp would fall in the period of its import instead. The parity test checks this on the fixture.
- The expiry forecast (accounts whose balance expires within N days by the programme's expiry policy) and the programme cost estimate (which reads each redemption's option and sale) are not aggregations over one schema. They stay out of the template in this change and are listed in tasks as their own follow-up, with the route answering from the existing code until then.
- Every other figure is meant to be the same; the parity test names any difference it finds.
- Downloads: `xlsx`, `ods`, `html` and `pdf` of the kpis and tiers routes are the engine's own file of the whole template, new with this change. The `csv` downloads stay the route's own until the engine can compute the liability, which needs a parameter inside a metric expression (ConductionNL/openregister#22703); moving them earlier would drop `estimatedLiability` and the programme cost from the KPI file.

## Out of scope
Loyalty accounts, the ledger writes, tiers and redemptions themselves. They are not reports.

Story: ConductionNL/pipelinq#5660
