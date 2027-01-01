# Tasks

- [ ] 1.1 Check that `@conduction/nextcloud-vue` in `package.json` is a release carrying nextcloud-vue#3767 (merged) and the chart and table widgets the page uses; bump it if not. The computed fields of nextcloud-vue#3782 (open, PR 3830) are not needed by this design.
- [x] 2.1 `ForecastTrendMath` and `ForecastTrendService`: port `sumSnapshotsByDate`, `commitMovements` and `accuracyRows` from `src/services/forecastMath.js`, resolve the current and previous period on the server, add display names. The slipped deals (`slips`) are added with 2.2.
- [x] 2.2 `GET /api/forecast/trend` in its own `ForecastTrendController` (so the snapshots controller keeps its constructor) with route, `ownerId` and `level`, and the same rights check as the snapshots endpoint, at the asked level and at the rep level the accuracy rows come from. The answer also carries `slips`, read through `ForecastSlipReader` (the lead schema and register resolved from the app config, the quarter's `slipped_from` window and the seller's `assignee` pushed to OpenRegister).
- [x] 2.3 Unit tests: the math, the service and the controller are done (`ForecastTrendMathTest`, `ForecastTrendServiceTest`, `ForecastTrendControllerTest`); `ForecastSlipRowsTest` ports the cases of `forecastSlipReason.spec.js` and `ForecastSlipReaderTest` covers the read. Still to do: a service test that a real OpenRegister filter syntax matches (needs a running stack).
- [ ] 3.1 Declare `ForecastTrend` as a `type: "dashboard"` page in `src/manifest.d/50-forecast.json`: line chart, movements table, slipped deals table, accuracy table, reps select.
- [ ] 3.2 The Forecast page shows the trend as a tab of the declared page.
- [ ] 4.1 Delete `ForecastTrendView`, its registry entry and the specs that only exercised it; keep a manifest assertion that each table and the chart are declared.
- [ ] 5.1 Spec delta, `npm run check:manifest`, diff check, and `composer check:strict` once before the PR.
