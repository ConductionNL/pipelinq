# The zgw-api-bridge spec describes only what pipelinq does

## Why

`ZrcClient` says it in its header and `lib/Settings/register.d/80-zgw-api-bridge.json` says it in the
register: ZGW writes (zaak, document, besluit) are routed through the OpenConnector ZGW connector
(ADR-085). The spec still described those writes, so the coverage report kept them as uncovered and
workers kept checking scenarios that no code in this app can satisfy.

## What changes

- REQ-ZGW-002 describes the reads and reports pipelinq has (getZaak with its ETag, addStatus, rollen); the
  "createZaak persists URL mapping" scenario is removed.
- REQ-ZGW-003 (DRC) and REQ-ZGW-004 (BRC) say the writes are delivered by OpenConnector; their scenarios are removed.
  The besluittype pre-flight that pipelinq keeps moves to REQ-ZGW-005 as its own scenario, with its tests.
- REQ-ZGW-009 keeps the ETag capture on read; PATCH with If-Match and the 412 handling go to OpenConnector.
- "addStatus appends to zaak" states what `ZrcClient::addStatus` does: POST /statussen, return the status URL.
  Caching the latest status URL on the mapping is not built and is no longer claimed.
- "clock-skew rejection surfaces clearly" states what `ClockSkewException` carries: the URL and status in the
  message, the local time as `observedTime`, no retry. Putting both timestamps in the message is not built.

## Impact

`openspec/specs/zgw-api-bridge/spec.md` only. No code change. Story: ConductionNL/pipelinq#6799.
