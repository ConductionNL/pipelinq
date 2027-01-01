# Contract figures routes read the engine

## Why
The contract figures became the engine template `contract-figures` in the change `contract-figures-report-template`. The routes still answered from `RecurringRevenueService`, so pipelinq carried a second path for the same figures. This change points the two metrics routes at the engine and removes the old service (story ConductionNL/pipelinq#6892, split from #5662).

## What changes
- `GET /api/contracts/metrics/summary` answers `mrr`, `arr`, `activeCount` and `expiringCount` from the engine's render of `contract-figures`; `GET /api/contracts/metrics/renewal` answers `renewed`, `churned`, `renewalRate` and `churnedMrr` from the same render for the asked period. The answer has the shape it had before.
- A new `ContractFiguresReader` renders the template and reads the figures out of its table rows.
- The engine applies the caller's read rights when it counts, and gives exports and schedules of the template (csv, xlsx, ods, html, pdf) without code in pipelinq.
- `RecurringRevenueService`, its interface, its binding and its test are removed. One contract's figures (`ContractFiguresService`) keep their own month arithmetic.
- When the engine cannot render the report the routes answer 503 instead of zeros.

## Still to do in this story
The appointment figures routes (`AppointmentFiguresController`, `BookingFiguresService`) still answer from their own code; a next slice points them at the template `appointment-figures`.

## Differences
- ARR is annualised from the unrounded MRR, as pinned in `contract-figures-report-template`.
- The per-client recurring value (`computeClientMrr`) had no caller in the app and is dropped with the service.

Story: ConductionNL/pipelinq#6892
