# Tasks

- [x] Port `erfc`, `chiSquarePValue`, `variantStats` and `higherVariant` from `src/services/abTest.js` to a PHP service, with parity tests.
- [x] `BlastController::performanceOverview()` (or a small `BlastPerformanceService`) reusing the logic behind the existing `blast#performance` and `blast#attribution` routes, with no per-blast HTTP fan-out.
- [x] Route `GET /api/blasts/performance` in `appinfo/routes.php`, before `/api/blasts/{id}`.
- [x] OpenSpec change `openspec/changes/blast-performance-endpoint/` with these scenarios.
