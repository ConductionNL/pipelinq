# POS staff sales report as an engine template

## Why
Pipelinq computes the POS staff sales report in its own code: `PosStaffReportService` (516 lines) and `PosStaffReportController` behind `GET /api/pos/reports/staff-sales`. OpenRegister's report engine already computes, exports and schedules report templates with the caller's rights. Keeping a second report path in the app means two places to fix, no exports and no schedules for this report. Procedures are configuration, so the report becomes a template that pipelinq ships and the engine renders.

## What changes
- Pipelinq's register configuration ships a report template `pos-staff-sales` over the `posTransaction` schema. One section per figure of today's report is grouped by `staffMemberId`:
  - `transactionCount`: COUNT over status confirmed, settled or refunded
  - `positiveTotal` / `refundedTotal`: SUM of `total` over confirmed and settled, and over refunded
  - `positiveTax` / `refundedTax`: the same for `totalTax`
- `GET /api/pos/reports/staff-sales` answers from the engine's json render of that template. The service keeps only the step that nets each staff member's sums (total = positive minus refunded, rounded to cents) and adds display names from `posStaff`. The PHP fallback that read every transaction is removed: the engine refuses a render it cannot run instead of guessing.
- Exports and schedules are the engine's, for every format it writes.
- A parity test runs the old service and the template over one fixture and compares every figure.

## Open design point
The engine's calculated metric (`SUM(...) - SUM(...)`) yields one value for the whole period, not one per group. So it cannot net the refunds per staff member in a single section. Two ways forward:
1. Keep the netting in pipelinq, as above: five grouped sections, netted by staff id in a few lines (this proposal).
2. Add a per-group calculated metric to the engine (a story under openregister's report-engine epic, next to openregister#17178 "arithmetic between metrics"). The app code would then be gone entirely, and the template alone gives the net figure.

This change takes option 1, so the report moves now. When the engine gains option 2, the netting step goes and the template carries the net sections.

## Differences from the old report
- The figures are the same. The parity test (`tests/Unit/Service/PosStaffReportGoldenTest.php`) runs the shipped template over the old golden fixture and compares every figure with the old reduce.
- The engine always counts in a period. The route asks for every transaction created from 1 January 1970 up to today (the template's date property is `_created`), which is every transaction the old report counted.
- The old report fell back to reading up to 5,000 transactions in PHP when aggregation failed. That fallback is gone: when the template is missing or the engine refuses, the route answers 500 and the error is logged.
- Pipelinq has no screen for this report; the route is its only reader. Exports and schedules are the engine's own (`POST /api/reports/generate` with `templateId` `pos-staff-sales`, and the engine's report schedules). Those show the five grouped sections, sales and refunds side by side, not the net per staff member, until the engine has a per-group calculated metric.
- The template is a seed object in pipelinq's register configuration (version 1.19.0). It is imported only when OpenRegister's report-templates register exists, which OpenRegister's own repair step creates.

## Out of scope
The POS staff list, roles and PIN login. They are not reports.

Story: ConductionNL/pipelinq#5653
