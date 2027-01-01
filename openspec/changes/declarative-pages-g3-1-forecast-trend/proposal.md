# ForecastTrend is manifest config

The Forecast trend page (`/forecast/trend`) stops being a hand-written view and becomes a declared dashboard page over one aggregate endpoint (story 6987).

## What the page does today

`ForecastTrendView` (`src/views/forecast/ForecastTrend.vue`, 606 lines) reads the forecast snapshots of the current fiscal quarter in the browser and derives four things from them itself:

1. The weekly series: snapshots summed by date (`sumSnapshotsByDate`), drawn as one bar per week.
2. The week-on-week movements: which seller's commit moved into or out of commit since the previous snapshot (`commitMovements`), with display names read one user at a time.
3. The slipped deals of the quarter with their reasons (`fetchSlippedDeals`).
4. Last quarter's accuracy per seller (`accuracyRows`, `accuracyBand`), from a second snapshots read.

The current period (`Q3-2027`) is computed in the browser from the clock, and a free-text rep field scopes the whole page. The same view is embedded in the Forecast page for the chosen level.

## Why a plain manifest page is not enough yet

The page declares widgets over one endpoint (nextcloud-vue#3767, merged). Every widget would read its part of an answer, so the answer has to exist. Today it does not: the series, the movements, the accuracy rows and the display names are all computed client-side from raw snapshot rows. `GET /api/forecast/snapshots` also refuses a request without `periodId`, and a page control cannot supply "the current quarter".

## Decision

1. Add `GET /api/forecast/trend` (`ForecastController`), which takes an optional `ownerId` and `level` and answers `{ periodId, series, movements, slips, accuracy }`. The period is resolved on the server from the fiscal calendar the roll-up already uses, so no page control has to compute it. Movements and accuracy rows carry the seller's display name.
2. Move `sumSnapshotsByDate`, `commitMovements` and `accuracyRows` from `forecastMath.js` into a PHP service (`ForecastTrendService`) with unit tests that port the existing vitest cases, so the numbers cannot change in the move.
3. Declare `ForecastTrend` as a `type: "dashboard"` page: a line chart widget (commit, best case, pipeline from `series`), a movements table, a slipped-deals table and an accuracy table, all with the same `endpointSource`, and a reps select as the page scope control.
4. The Forecast page embeds the trend as a tab of the same declared page instead of mounting the view.
5. Delete `ForecastTrendView`, its registry entry and the specs that only exercised it; the behaviour they proved moves to the PHP tests and a manifest assertion.

## Out of scope

The Forecast roll-up page itself (`ForecastDashboardView`) stays as it is; it has its own story.

## Open points for review

- The weekly bars become a line chart of three series (commit, best case, pipeline), as the audit asks. If the team prefers to keep "on track per week" as one bar series, the chart widget's `chartKind` is `bar` with one series; the endpoint answers both.
- The rep control is a select of the reps with snapshots (from the same answer), replacing the free-text user id field.
