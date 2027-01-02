# The Blast performance page is manifest config

## Why

`/blasts/performance` was a hand-written view of 1,600 lines (`PerformanceDashboard.vue`) that worked out its A/B verdict in the browser and sent one request per blast. It shared none of the fleet's page chrome (pipelinq#6988, part of pipelinq#6511).

## What changes

- The page is a declared `type: "dashboard"` page: a `days` period filter, two headline stats that read the attribution totals of `GET /api/blasts/performance`, and one tabs widget with Overview, A/B testing and Attribution to deals.
- The three tabs are registered widgets over one section component (`BlastPerformanceSection`); they share one read per period (`readBlastPerformance`).
- `PerformanceDashboard.vue` and the specs that read its source are removed; the verdict now comes from the server (`AbTestStatistics`).
- The endpoint answers each blast's unsubscribed count and takes `days` (days back from today) as well as `from` and `to`, so a stat widget can ask for a period without working out dates.

## Not carried over

The A/B tab no longer shows the subject line of each variant (it needed one template read per variant, which the endpoint does not make), and draws every pair in full instead of the newest in full and the rest as a summary line. The blast list is no longer capped at 50 and lists only blasts that have a send moment, as the endpoint does.

## Tracking

pipelinq#6988, depends on pipelinq#7113.
