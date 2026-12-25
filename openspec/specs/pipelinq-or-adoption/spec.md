---
status: done
---

# Pipelinq OpenRegister-Adoption Specification

## Purpose

Track the cross-cutting work that aligns pipelinq with the shared OpenRegister
abstractions and multi-tenant deployment model. This slice covers Phase 7
(admin-config) and Phase 8 (manifest adoption). Phase 7 moves hardcoded
constants (background-job timing, business hours, third-party API base URLs,
cache TTL, default review intervals) into admin-config so they are tunable per
deployment without code changes, while preserving current behavior for any
install that leaves them unconfigured. Phase 8 ships the OpenSpec coordination
manifest (`openspec/manifest.yaml`) declaring pipelinq's tier, OpenRegister
dependency, the shared specs it consumes, the minimum OR version, and its
object-store-exemplar role. The Phase 9 multi-tenancy + i18n runtime-adoption
consumes are declared in the manifest; their runtime adoption is deferred until
the nc-vue / OpenRegister prerequisites ship.

@e2e exclude pure backend/config-adoption slice: admin-config constant migration (PHP services/BackgroundJob), openspec/manifest.yaml declarations, createObjectStore tenant-context wiring, and Accept-Language API negotiation — no UI surface; covered by PHPUnit, manifest assertions, and Newman.

## Requirements

### Requirement: Tenant-tunable values move to admin-config

Hardcoded constants flagged in `.claude/audit-2026-05-03/04-hardcoded.md` SHALL move to
admin-config. Default values SHALL preserve current behavior.

#### Scenario: Background-job intervals are admin-config

- **GIVEN** an admin sets `pipelinq.task_expiry.poll_interval_seconds = 1800`
- **WHEN** `TaskExpiryJob` runs
- **THEN** the poll interval SHALL be 1800
- **AND** no `INTERVAL = 900` constant SHALL exist in `lib/BackgroundJob/TaskExpiryJob.php`.

#### Scenario: Business hours are tenant-tunable

- **GIVEN** an admin sets
  `pipelinq.task.business_hour_start = 9` and `pipelinq.task.business_hour_end = 18`
- **WHEN** `TaskService` evaluates whether a moment is within business hours
- **THEN** business hours SHALL be 09:00-18:00 in the tenant's configured timezone
- **AND** no `BUSINESS_HOUR_START = 8` or `BUSINESS_HOUR_END = 17` constant SHALL exist
  in `lib/Service/TaskService.php`.

#### Scenario: Third-party API base URLs are admin-config

- **GIVEN** an admin sets `pipelinq.kvk.api_base_url` to a regional endpoint
- **WHEN** `KvkApiClient` makes a request
- **THEN** the request SHALL go to the configured URL
- **AND** the constant `API_BASE` SHALL no longer exist in
  `lib/Service/KvkApiClient.php`.

#### Scenario: Defaults preserve current behavior

- **GIVEN** a fresh pipelinq install with no admin-config overrides
- **WHEN** any service reads a value migrated under Phase 7
- **THEN** the value SHALL equal the constant value listed in
  `.claude/audit-2026-05-03/04-hardcoded.md`.

### Requirement: pipelinq declares its manifest

pipelinq SHALL ship `openspec/manifest.yaml` declaring `tier: 3` (frontend exemplar),
`dependencies: ["openregister"]`, the consumed shared specs, the minimum OR version, and
its exemplar role.

#### Scenario: Manifest declares exemplar role

- **GIVEN** `openspec/manifest.yaml` declares
  `pipelinq.role: object-store-exemplar` (or equivalent key from `adopt-app-manifest`)
- **WHEN** Hydra coordination loads the manifest
- **THEN** it SHALL recognize pipelinq as the reference implementation.

#### Scenario: Manifest pins minimum OR version including contacts-actions

- **GIVEN** the spec-rewrites slice depends on the `contacts-actions` provider in OR
- **WHEN** the manifest declares minimum OR version
- **THEN** the version pin SHALL include the OR release that ships
  `contacts-actions`.

### Requirement: pipelinq consumes shared multi-tenancy + i18n specs

pipelinq SHALL consume `multi-tenancy-context`, `i18n-source-of-truth`, and
`i18n-api-language-negotiation`.

#### Scenario: createObjectStore receives tenant context explicitly

- **GIVEN** the nc-vue `multi-tenancy-context` composable is available
- **WHEN** `src/store/modules/object.js` invokes `createObjectStore('object', {...})`
- **THEN** the factory call SHALL pass the tenant context from `useTenantContext()`
  explicitly (formalising the implicit dependency).

#### Scenario: API respects Accept-Language

- **GIVEN** a client sends `Accept-Language: nl-NL` to pipelinq
- **WHEN** the response includes a translatable label or description
- **THEN** the field SHALL return the Dutch translation per OR's negotiation spec.

### Requirement: Initial state is computed only for requests that render a page

pipelinq SHALL skip computing and serialising initial state on requests that
render no template — an object create, a webhook, a DAV call — because building
it walks the appstore catalogue to resolve dependency statuses, and on those
requests the result is serialised into a response nobody reads. This is
pipelinq's adoption of the OpenRegister object-write cost finding recorded in
ADR-076.

The classification SHALL err toward treating a request as page-rendering: a
misjudged page request costs an optimisation, whereas a misjudged API request
would remove state a page needs.

#### Scenario: A rendered pipelinq page still carries its initial state

- **GIVEN** an authenticated user opens a pipelinq page in the browser
- **WHEN** the app boots and classifies the request as page-rendering
- **THEN** the rendered document SHALL contain the serialised
  `initial-state-pipelinq-config` payload, proving the skip did not strip state
  from a request that genuinely renders.

### Requirement: Lead-management computed fields use calculation annotation

The lead's computed fields SHALL be declared as `x-openregister-calculations` on the
lead schema in `lib/Settings/pipelinq_register.json` (with the qualification-score
criteria applied by `register.d/99-zzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzz-lead-score-criteria.json`),
not computed or written by service code: `qualificationScore` (materialised on every
save), `daysSinceActivity` (staleness), `daysInStage` (aging), `weightedValue`
(probability-weighted value), `winProbability` and `isFinished` (not materialised, so
fresh on read). Synced from the archived change `pipelinq-or-archival-calculations`.

#### Scenario: Qualification score is a backend calculation

@e2e exclude schema declaration, no UI of its own: tests/Unit/Settings/RegisterAnnotationsTest.php and tests/Unit/Service/LeadScore/LeadScoreCriteriaTest.php assert the annotation and its criteria; tests/vitest/leadScore.spec.js covers the read side.

- **GIVEN** the lead schema declares `x-openregister-calculations.qualificationScore`
- **WHEN** a lead is saved
- **THEN** OpenRegister SHALL materialise the score on the object
- **AND** the lead form SHALL NOT offer the field for editing (`readOnly`).

#### Scenario: Staleness, aging and weighted value are calculations

@e2e exclude schema declaration, no UI of its own: tests/Unit/Settings/RegisterAnnotationsTest.php asserts the declared calculations.

- **GIVEN** the lead schema declares `daysSinceActivity`, `daysInStage` and `weightedValue`
  as calculations with `materialise: false`
- **WHEN** any of these fields is read
- **THEN** the value SHALL be derived from its calculation expression at read time, not
  written by service code.

### Requirement: pipelinq is the createObjectStore exemplar

The pipelinq frontend SHALL keep `src/store/modules/object.js` as the reference
implementation of the nextcloud-vue `createObjectStore` pattern, built with
`filesPlugin()`, `auditTrailsPlugin()`, `relationsPlugin()` and
`registerMappingPlugin()` (plus pipelinq's own plugins). Future OR-abstraction audits
SHALL cite this requirement and SHALL NOT flag the file as duplication. Synced from the
archived change `pipelinq-or-spec-rewrites`.

#### Scenario: createObjectStore usage is preserved

@e2e exclude audit rule about a source file, nothing a page shows.

- **GIVEN** this requirement exists in the capability spec
- **WHEN** a future OR-abstraction audit reviews pipelinq
- **THEN** the auditor SHALL cite this requirement and SHALL NOT flag
  `src/store/modules/object.js` as needing a rewrite.
