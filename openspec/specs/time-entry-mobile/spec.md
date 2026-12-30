---
status: done
---

# time-entry-mobile Specification

## Purpose
Provides a mobile, installable PWA timer that captures hours offline and submits them to the OpenRegister time-tracker leaf rather than a Pipelinq schema. The mobile-specific layer is limited to a PWA shell, an IndexedDB offline buffer, and a sync queue that idempotently flushes buffered captures to the leaf on reconnect, renders responsively with touch-sized controls, and attaches optional GPS as leaf capture metadata.
## Requirements
### Requirement: REQ-001 — Mobile capture persists to the time-tracker leaf, not a pipelinq schema

The mobile timer SHALL persist captured hours to the OpenRegister time-tracker
leaf's capture endpoints; Pipelinq SHALL NOT introduce or extend a `timeEntry`
schema for the mobile path (hydra ADR-022).

#### Scenario: Buffered entries submit to the leaf on reconnect
@e2e tests/e2e/mobile-timer.spec.ts

- **GIVEN** a user starts/pauses/stops the timer on a mobile browser with no
  network
- **WHEN** the device reconnects
- **THEN** the buffered captures SHALL be submitted to the time-tracker leaf via
  the OR integration link endpoints
- **AND** no pipelinq-owned `timeEntry` object SHALL be created
- **AND** submission SHALL be idempotent (a buffered entry already accepted by
  the leaf is not duplicated).

### Requirement: REQ-002 — PWA shell and offline buffering are the only mobile-specific code

The mobile-specific layer SHALL consist of a PWA shell, an offline buffer and a sync queue; it SHALL NOT contain a parallel timer engine or capture data model. The offline buffer and sync queue SHALL be the generic nextcloud-vue composable `useOfflineQueue` (IndexedDB-backed, one idempotency key per pending write, flushed on the `online` event), so any app can reuse it; pipelinq SHALL NOT keep a time-specific copy. The mobile timer page SHALL show how many entries are waiting to be sent while offline.

#### Scenario: Offline buffer + sync queue wrap the leaf capture action
@e2e tests/e2e/mobile-timer.spec.ts

- **GIVEN** the mobile timer page
- **WHEN** the user records time offline
- **THEN** `useOfflineQueue` SHALL keep each capture in IndexedDB with an idempotency key
- **AND** SHALL flush them to the leaf on the `online` event
- **AND** the timer state/duration semantics SHALL match the leaf's, not a pipelinq-local definition.

#### Scenario: Pending entries are visible
@e2e tests/e2e/mobile-timer.spec.ts

- **GIVEN** the user recorded three entries without a connection
- **WHEN** they look at the mobile timer page
- **THEN** it says "3 entries waiting to be sent"
- **AND** after the connection returns and the queue is flushed it no longer shows the line

### Requirement: REQ-003 — Mobile view meets touch + responsive targets

The mobile timer view SHALL render without horizontal scrolling at 375 px and
768 px and provide touch targets of at least 48×48 px.

#### Scenario: Responsive, installable mobile timer
@e2e tests/e2e/mobile-timer.spec.ts

- **GIVEN** the PWA manifest and the mobile timer page
- **WHEN** loaded on a mobile viewport ≤768 px or in `standalone` display mode
- **THEN** the view SHALL render full-viewport with ≥48×48 px Start/Pause/Stop
  targets and an offline status banner
- **AND** the PWA manifest SHALL allow "Add to Home Screen" on Android/iOS.

### Requirement: REQ-004 — Optional GPS is leaf metadata, not a pipelinq schema field

When GPS is granted, the captured location SHALL be attached to the leaf capture
as metadata; Pipelinq SHALL NOT add a schema field for it.

#### Scenario: GPS attaches to the leaf capture

@e2e exclude covered by tests/vitest/mobileTimer.spec.js 'adds the location to the note when it is switched on for this device, read once at the start', 'reads no location while it is off' and 'is a routed page with a menu entry, a registered component and no time entry schema of its own' (vitest): with location capture switched on, the position is read once when the timer starts and handed to the leaf capture in its note (`Location: 52.09074, 5.12142`), nothing is read while it is off, and pipelinq declares no time entry schema of its own.

- **GIVEN** the user has granted location permission and GPS capture is enabled
- **WHEN** the timer starts
- **THEN** latitude/longitude SHALL be attached to the leaf capture's
  description/metadata payload
- **AND** no pipelinq schema extension SHALL be introduced to store it.

