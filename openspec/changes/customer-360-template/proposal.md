# Customer 360 analytics as an engine template

## Why
Pipelinq computes its customer 360 analytics in its own code: `AnalyticsService` (1,655 lines, `getOverview`, `getTrends`, `getFunnels`, `getCommercialOverview`) and `AnalyticsController` behind `GET /api/analytics/overview`, `/trends`, `/funnels` and `/commercial`. OpenRegister's report engine already computes, exports and schedules report templates with the caller's read rights, and since openregister#17178 and #17165 it has arithmetic between metrics and a json output that widgets can read. Keeping a second report path in the app means two places to fix, and no exports or schedules for these figures. Procedures are configuration, so the analytics become a template that pipelinq ships and the engine renders, as the POS staff sales report did (`openspec/changes/archive/2026-12-26-pos-staff-sales-template`).

## What changes
- Pipelinq's register configuration ships a report template `customer-360` with one section per figure the four analytics routes return today. The figures are moved one at a time, the overview first; each slice adds its sections, its parity test and its route switch.
- `GET /api/analytics/*` answer from the engine's json render of that template, and the dashboard widgets (`ReportExportPanel`, `NaviAnalyticsWidget`, `LeadAnalyticsSection`) read the same render. Exports and schedules are the engine's.
- A parity test runs the old service and the template over one fixture and compares every figure. A deliberate difference is named in this proposal.
- When every figure is moved, `AnalyticsService` and `AnalyticsController` are removed with their tests, and the routes either answer from the engine render or are removed.

## Differences from the old analytics
None yet. Each slice lists here any figure the engine computes differently, with the reason.

Story: ConductionNL/pipelinq#5659
