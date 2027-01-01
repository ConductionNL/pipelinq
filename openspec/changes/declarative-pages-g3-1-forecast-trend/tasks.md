# Tasks

- [ ] 1.1 Check that `@conduction/nextcloud-vue` in `package.json` is a release carrying nextcloud-vue#3767 (merged) and the chart and table widgets the page uses; bump it if not. The computed fields of nextcloud-vue#3782 (open, PR 3830) are not needed by this design.
- [x] 2.1 `ForecastTrendMath` and `ForecastTrendService`: port `sumSnapshotsByDate`, `commitMovements` and `accuracyRows` from `src/services/forecastMath.js`, resolve the current and previous period on the server, add display names. The slipped deals (`slips`) are added with 2.2.
- [ ] 2.2 `GET /api/forecast/trend` in `ForecastController` with route, `ownerId` and `level`, and the same rights check as the snapshots endpoint.
- [ ] 2.3 Unit tests: the service (series, movements, accuracy, period) and the controller (scope to one rep, refused without rights), porting the cases of `forecastTrendBars.spec.js`, `forecastAccuracy.spec.js` and `forecastSlipReason.spec.js`.
- [ ] 3.1 Declare `ForecastTrend` as a `type: "dashboard"` page in `src/manifest.d/50-forecast.json`: line chart, movements table, slipped deals table, accuracy table, reps select.
- [ ] 3.2 The Forecast page shows the trend as a tab of the declared page.
- [ ] 4.1 Delete `ForecastTrendView`, its registry entry and the specs that only exercised it; keep a manifest assertion that each table and the chart are declared.
- [ ] 5.1 Spec delta, `npm run check:manifest`, diff check, and `composer check:strict` once before the PR.
