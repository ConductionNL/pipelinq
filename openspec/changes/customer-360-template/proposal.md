# Customer 360 analytics as an engine template

## Why
Pipelinq computes its customer 360 analytics in its own code: `AnalyticsService` (1,655 lines, `getOverview`, `getTrends`, `getFunnels`, `getCommercialOverview`) and `AnalyticsController` behind `GET /api/analytics/overview`, `/trends`, `/funnels` and `/commercial`. OpenRegister's report engine already computes, exports and schedules report templates with the caller's read rights, and since openregister#17178 and #17165 it has arithmetic between metrics and a json output that widgets can read. Keeping a second report path in the app means two places to fix, and no exports or schedules for these figures. Procedures are configuration, so the analytics become a template that pipelinq ships and the engine renders, as the POS staff sales report did (`openspec/changes/archive/2026-12-26-pos-staff-sales-template`).

## What changes
- Pipelinq's register configuration ships a report template `customer-360` with one section per figure the four analytics routes return today. The figures are moved one at a time, the overview first; each slice adds its sections, its parity test and its route switch.
- `GET /api/analytics/*` answer from the engine's json render of that template, and the dashboard widgets (`ReportExportPanel`, `NaviAnalyticsWidget`, `LeadAnalyticsSection`) read the same render. Exports and schedules are the engine's.
- A parity test runs the old service and the template over one fixture and compares every figure. A deliberate difference is named in this proposal.
- When every figure is moved, `AnalyticsService` and `AnalyticsController` are removed with their tests, and the routes either answer from the engine render or are removed.

## Figures, first slice: the overview
`getOverview(period)` returns four figures for the period (7, 30 or 90 days back from now) and the same four for the period before it (`previousPeriod`):
- `leadConversionRate`: of the leads created in the window (`createdAt`, else `created`, else `expectedCloseDate`), the share with status `won`, in percent to one decimal; null when there are none.
- `avgRequestResolutionTime`: over the request tickets resolved in the window (`resolvedAt`, else `completedAt`), the mean of resolved minus `occurredAt`, in hours to two decimals.
- `contactMomentVolume`: the number of contact-moment tickets whose `occurredAt` (else `createdAt`) falls in the window.
- `customerSatisfactionScore`: always null today; the survey responses moved to the forms leaf and are not read. The template leaves this figure out until they are, and the overview keeps answering null for it.

## Differences from the old analytics
Each slice lists here any figure the engine computes differently, with the reason.
- `leadConversionRate` reads one date field, `createdAt`. The old code also dated a lead by `created` or `expectedCloseDate` when `createdAt` was empty; the engine leaves such a lead out of the period. Every lead pipelinq writes carries `createdAt`, so only rows imported without it differ. `Customer360TemplateGoldenTest::testALeadWithoutCreatedAtIsTheNamedDifference` pins this.
- `contactMomentVolume` reads `occurredAt` only. The old code also dated a contact moment by `createdAt` when `occurredAt` was empty; the engine leaves such a ticket out. A contact moment is always written with `occurredAt`, so only imported rows can differ. The section counts the ticket schema of pipelinq's own register (`register.d/99-unify-ticket-supertype.json`) with `ticketType` `interaction`, the filter `TicketService::findByType` used.
- `avgRequestResolutionTime` is `DATEDIFF(resolvedAt, occurredAt, 'hours')` over the request tickets resolved in the period, to two decimals. The old code also took `completedAt` when `resolvedAt` was empty, and counted a request resolved before it occurred as 0 hours; the engine reads `resolvedAt` only and averages the difference as it is. `completedAt` is kept for legacy rows only, and a negative duration is a data error the report should show rather than hide.
- The windows are whole days. The old overview counted back from the current second (`now` minus 30 days); the engine takes a period of dates, so a month is today and the 29 days before it, and the previous period is the 30 days before that. A figure can therefore move by what happened in the part of a day at either edge.
- The `leads` and `pipeline-value` trends are series per `day`, `week` and `month` (`leadsPerDay` to `pipelineValuePerMonth`); the route picks the one its period used (week and month by day, quarter by week, year by month). The old trend cut the window into buckets of 1, 7 or 30 days counted from its start, the engine into calendar days, weeks and months. Day buckets agree; week and month buckets start on the calendar's boundaries instead of on the window's first second, so their dates and edges move.
- `requests-by-category` is the grouped section `requestsByCategory` over the request tickets, by `occurredAt` only (the old code fell back to `createdAt`). Empty categories and zero counts are left out and the largest count comes first, as before; categories with equal counts keep the engine's order instead of the order they were first met.
- The funnels count over all time, as before, but the engine still narrows by each section's date field from 1970 on: a lead without `createdAt` or a request without `occurredAt` is no longer counted. The statuses are fixed `rows`, so a status with no objects shows 0 as before; the shares are computed in `Customer360ReportService` with the old rounding.
- `pipeline-by-stage` is two grouped sections over the open leads: `openValueByStage` (the sum of `value`) and `openStageOrder` (the lowest `stageOrder`), read over all time as before. The old code sorted a stage by the `stageOrder` of the first lead it met; the engine gives the lowest, which is the same while every lead of a stage carries the same order. A lead without `createdAt` drops out of the all-time read.
- `previousPeriod` is a second render of the same template for the window before (`Customer360ReportService`), not a section: the engine's `compareWithPreviousYear` compares with a year earlier, not with the window before.

## Open points
- `revenue` (decided, cb-7): one series per part, each with its own status and date field, added up per bucket in `Customer360ReportService`: settled POS sales by `settledAt`, confirmed POS sales by `confirmedAt`, won lead value by `stageEnteredAt`. The old fallbacks (`created`, `createdAt`, `expectedCloseDate`) are dropped, so a row without its own date no longer counts. `top-customers` follows the same split, grouped by client (done); `revenue-by-product-category` and the commercial overview follow.

Story: ConductionNL/pipelinq#5659
