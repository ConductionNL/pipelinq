# One endpoint answers the blast performance overview

## Why

The Blast performance page computes its figures in the browser. The A/B tab runs a chi-square test per pair in JavaScript, and the Attribution tab sends one request per blast and adds the answers up. The page cannot become manifest config over shared widgets while the figures only exist in the browser (pipelinq#6988, the `_note` on `/blasts/performance` in `src/manifest.d/75-marketing-blasts.json`).

## What changes

- `GET /apps/pipelinq/api/blasts/performance?from=&to=` answers the whole page in one read: `overview` (one row per blast sent in the period), `abTests` (one row per A/B pair with its p-value, the higher variant and whether the verdict is final) and `attribution` (attributed deals and value per blast and in total).
- The chi-square arithmetic moves to a PHP class, `AbTestStatistics`, held to the same answers as `src/services/abTest.js` by parity fixtures.
- Only blasts the caller may read are counted: the endpoint reads the same blast listing as `GET /api/blasts`, behind the same CRM check as the per-blast `performance` and `attribution` endpoints.

## Out of scope

Rewriting `PerformanceDashboard.vue` or the manifest page onto this endpoint; that is pipelinq#6988.

## Tracking

pipelinq#7113
