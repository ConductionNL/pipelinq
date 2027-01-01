# Contract figures routes read the engine

## Why
The contract figures became the engine template `contract-figures` in the change `contract-figures-report-template`. The routes still answered from `RecurringRevenueService`, so pipelinq carried a second path for the same figures. This change points the two metrics routes at the engine and removes the old service (story ConductionNL/pipelinq#6892, split from #5662).

## What changes
- `GET /api/contracts/metrics/summary` answers `mrr`, `arr`, `activeCount` and `expiringCount` from the engine's render of `contract-figures`; `GET /api/contracts/metrics/renewal` answers `renewed`, `churned`, `renewalRate` and `churnedMrr` from the same render for the asked period. The answer has the shape it had before.
- A new `ContractFiguresReader` renders the template and reads the figures out of its table rows.
- The engine applies the caller's read rights when it counts, and gives exports and schedules of the template (csv, xlsx, ods, html, pdf) without code in pipelinq.
- `RecurringRevenueService`, its interface, its binding and its test are removed. One contract's figures (`ContractFiguresService`) keep their own month arithmetic.
- When the engine cannot render the report the routes answer 503 instead of zeros.

- `GET /api/appointment-services/{id}/figures` answers from `appointment-figures` through `AppointmentFiguresReader`, rendered for this week and for this month. `BookingFiguresService::serviceFigures()` is removed; the resource figures stay there, because the booked-minutes sum has no template yet.

## Still to do in this story
A template for a resource's booked minutes, so `BookingFiguresService` can go too; and a live render to check the time-zone edge below.

## Differences
- **The engine compares calendar days.** The old service read `startAt` in the server's time zone, so a booking stored as 23:30 UTC on a Sunday was next week in Amsterdam. The engine reads the stored day. The test that pinned the local week is removed with the old code; a live render decides whether the edge needs a fix in the engine.
- ARR is annualised from the unrounded MRR, as pinned in `contract-figures-report-template`.
- The per-client recurring value (`computeClientMrr`) had no caller in the app and is dropped with the service.

Story: ConductionNL/pipelinq#6892
