# Commercial dashboard data

## Why

The approved commercial dashboard (design-system board conduction/LpCommercial,
README section "Het commerciële dashboard (14 Dec 2026)") needs data pipelinq
does not record or compute yet: the weighted forecast counts every lead without
a qualification score as 0, there is no moment a lead was won or lost, and no
reason why a lead was lost.

## What changes

- The weighted forecast (AnalyticsService overview, RapportageService stage
  values) weighs a lead without a `qualificationScore` by the win chance of its
  stage, `pipeline.stages[].probability`. A score still wins; without either
  the lead weighs 0 as before.
- Next in this change: `lead.wonAt` / `lead.closedAt` stamped on the transition
  to won or lost, backfilled from `stageEnteredAt` in a repair step; a lost
  reason on the lead (enum plus free text) asked when a lead is marked lost;
  the conduction example set with realistic won, lost and stage data.

All schema changes are additive.
