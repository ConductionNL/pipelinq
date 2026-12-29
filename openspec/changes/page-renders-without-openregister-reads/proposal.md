# The app page renders without waiting on OpenRegister

## Why

On the Zuiddrecht demo (Nextcloud 35.0.4, OpenRegister 2.2.0-dev.20261224160338, pipelinq 0.6.0-beta.11) `GET /apps/pipelinq/` did not answer within 100 s for a non-admin user, and was reported as HTTP 500 after about 30 s, while shillinq, decidiq and the files app answered in about a second.

The page controller provides the `settings` initial state by calling `SettingsController::index()`. Its `screenPopPossible` field calls `IncomingCallFinder::isPossible()`, which calls `CtiService::loadConfig()`, which reads the CTI adapter config through an OpenRegister object search. On that instance a non-admin OpenRegister object list (`GET /apps/openregister/api/objects/1/1?_limit=1`) took 66.7 s and ended in HTTP 500, while the OpenRegister endpoints that read no objects answered in about one second. So the page render waited on the slowest dependency it has, and every waiting render held a PHP worker.

## What changes

- `SettingsController::pageAnswer()` builds the same settings answer from app config and the current user only, without `screenPopPossible`.
- `DashboardController::page()` carries `pageAnswer()` as the `settings` initial state, so no OpenRegister object is read while the page renders.
- `GET /api/settings` is unchanged and still answers `screenPopPossible`.
- The incoming-call card already treats a missing `screenPopPossible` as "ask the server", so it keeps working and needs no change.

## Impact

- One request more on installs where the screen pop is impossible: the card asks `GET /api/cti/incoming-call` once instead of reading the answer from the page.
- No tenant configuration is needed.
