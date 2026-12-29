# Programme cycles are planninq iterations

## Why
pipelinq's `programmeCycle` and planninq's new `iteration` are the same thing: a named time box with a period, a state and a versioned progress snapshot on every close. Ruben decided on 28 Dec 2026 to fold `programmeCycle` into `iteration` ("the concept is the same"), so a sprint and a programme cycle are one object, closed and snapshotted in one place (story ConductionNL/pipelinq#6381; the schema landed in ConductionNL/planninq#1876).

## What changes
- pipelinq no longer declares `programmeCycle`. A programme's cycles are the planninq iterations whose `programme` is the programme's uuid.
- `programmeTask.cycle` holds a planninq iteration uuid. It stays a plain uuid, so pipelinq does not require planninq.
- The programme page's Cycles widgets read planninq's `iteration` with `requiredApp: planninq`. Without planninq they show their set-up state and send no request. They are read-only: planninq creates, closes and snapshots iterations. The cycle column of the task lists resolves the name from planninq.
- `POST /api/programme-cycles/{cycleId}/close` is removed. Closing is planninq's action (`POST /apps/planninq/api/iterations/{id}/close`), which writes the snapshot. `GET /api/programme-cycles/{cycleId}/chart` stays and reads the iteration with the caller's rights: closed with snapshots means the last snapshot, otherwise the live figures of the programme tasks in it.
- The example set and the mock register no longer carry cycles.

## Not in this change
- Migrating stored `programmeCycle` objects. An iteration needs a planninq project, which a pipelinq cycle never had. Existing rows stay in the database without a schema in pipelinq's register. On an instance that used cycles, recreate them as iterations in planninq and set `programme`.
- A programme picker on planninq's iteration dialog. Today `iteration.programme` is set through the API, for example by integriq.
