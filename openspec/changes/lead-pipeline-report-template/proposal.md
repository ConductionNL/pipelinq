# The lead pipeline report as an engine template

## Why
Pipelinq computes its lead pipeline report in its own code: `RapportageService` behind `RapportageController` and the route `/api/rapportage/pipeline-stats`. OpenRegister's report engine already computes, exports and schedules report templates with the caller's read rights. A second report path in the app means two places to fix and no exports or schedules for these figures. Procedures are configuration, so the report becomes a template `lead-pipeline` that pipelinq ships and the engine renders (story ConductionNL/pipelinq#6889, split from ConductionNL/pipelinq#5658, the same move as `loyalty-report-template` and `contract-figures-report-template`).

## What changes
- A new fragment `lib/Settings/register.d/98-lead-pipeline-report.json` ships the report template `lead-pipeline` over `lead`, with an optional parameter `pipeline`.
- Section `stageValues`, grouped by `stage`, without a date window, filtered on `pipeline` when given: `count`, `totalValue` (sum of `value`) and `weightedValue` (sum of `value` x `qualificationScore` / 100).
- Section `sourcePerformance`, grouped by `source`, over the leads created in the period: `total`, `won`, `conversionRate` (won / total x 100, one decimal) and `avgWonValue` (two decimals).
- Section `agingBuckets`, a histogram of the open leads (not won, not lost) by whole days since their last change, with the buckets under 8, 8 to 14, 15 to 30 and 31 and more: the old 0-7d, 8-14d, 15-30d and 30d+.
- Five metric sections over the won and lost leads created in the period, one figure each: `wonCount`, `lostCount`, `winRate` (one decimal), `avgWonValue` and `avgLostValue` (two decimals). The old `winLoss` object is five sections because the engine reads a metrics list only on a grouped section; a `total` section with one would render as the number of leads. Section `daysToClose` gives the average days from creation to the last change (one decimal).
- A parity test runs the old `RapportageService` and the shipped template over one fixture and compares every figure.
- The old code stays in this slice; the next slice points the route and the Rapportage views at the engine and removes it.

## Differences from the old figures
- **The weighted value reads the qualification score only.** The old code falls back to the stage's win chance from the lead's pipeline when a lead has no `qualificationScore`. The score is materialised on every save, so a saved lead always has one; the fallback only served leads saved before the score existed. The engine cannot look a stage up inside a pipeline's `stages` list, so the template leaves the fallback out.
- **The aging buckets count leads, not value.** A histogram counts objects per bucket; the old buckets also summed each bucket's `value`. That sum needs a histogram with a metric in the engine, which is asked for in a follow-up engine story before the old code goes.
- **Every render has a period.** The old route counts every lead when no dates are given; an engine render always names a period, so the route asks for a period wide enough to hold every lead.
- **A lead without a source.** The old code groups a lead without a source under `unknown`; the engine does the same for a missing field, and an empty string is its own group there. The parity fixture pins the missing case.

- **Leads without a stage are not left out by a condition.** A `condition` on a grouped section sends it down the row path, which answers counts only and drops the metrics list (rendered on the Nextcloud 35 stack on 1 Jan 2027). So the template has no condition, and a lead without a stage gets its own group, where the old code left it out. Leaving it out again needs the engine to keep the metrics list under a condition (an engine story); until then the parity test names this group as a deliberate difference.
- **The period reads `_created`.** The engine's date window reads the stored column `_created`; `@self.created` as a `dateField` selected no lead on the stack.

## Out of scope
The leads, their stages and pipelines. They are not reports.

Story: ConductionNL/pipelinq#6889
