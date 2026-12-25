# ADR-004: OpenRegister consumers that are named like OpenRegister capabilities

**Status:** Accepted  
**Date:** 2026-12-18  
**Deciders:** Conduction Development Team

- **Gate 23 rules:** or-capability:mdm-surface, or-capability:semantic-handoffs
- **Sunset:** 2027-06-30

## Context

Hydra gate 23 (or-abstraction-anti-patterns, company ADR-022 and ADR-051) finds
app-local copies of capabilities OpenRegister owns. Its capability rows match on
file names: `*SyncQueue*.php` for the MDM sync queue (ADR-045) and
`*HandoffService*.php` for the semantic-handoff engine (ADR-051).

Two pipelinq classes match those names while doing what the ADRs ask, and a third is the temporary exception described below:

- `lib/Repair/DrainMdmSyncQueue.php` (gate 23 rules: or-capability:mdm-surface)
  is the one-time repair step that RETIRES the app-side MDM sync queue. It hands
  each in-flight `syncQueueItem` row to OpenRegister's WebhookService once and
  marks it terminal; it keeps no queue of its own
  (`openspec/specs/master-data-management/spec.md`, REQ-MDM-014).
- `lib/Service/SemanticHandoffService.php` (gate 23 rules: or-capability:semantic-handoffs)
  is the emit side of ADR-051: it resolves an implementer through
  `SemanticTypeResolver` and runs a declared `x-openregister-handoff` entry
  through OpenRegister's `HandoffService::execute`. Delivery, mapping and
  provenance stay in OpenRegister; the class holds no queue, retry or log. Its
  interface, `lib/Kernel/Contracts/SemanticHandoffServiceInterface.php` (gate 23 rules: or-capability:semantic-handoffs),
  is the same consumer's contract.

A third match is the time-billing handoff service,
`lib/Service/TimeBillingHandoffService.php` (gate 23 rules: or-capability:semantic-handoffs),
with its contract `lib/Kernel/Contracts/TimeBillingHandoffServiceInterface.php`
(gate 23 rules: or-capability:semantic-handoffs). It posts a BATCH (all approved,
un-billed time entries of one client and period, one deterministic batch id,
per-entry pending/synced/failed stamps) to shillinq's time-intake route.
OpenRegister's `x-openregister-handoff` maps ONE source object per handoff
(`HandoffSourceRef`) and has no aggregate source, so the batch cannot be
declared there yet. The request is tracked in
ConductionNL/openregister#16424.

## Decision

The classes above keep their names. The first two are recorded here as
consumers of the OpenRegister capability, not copies of it. The time-billing
service is recorded as a temporary exception under the ADR-022 exception
clause: it stays app-local until OpenRegister can hand off an aggregate
(ConductionNL/openregister#16424), then moves to `x-openregister-handoff`.
Each path is covered for its own row only.

## Consequences

- Gate 23 prints every suppression on every run, naming this ADR.
- The sunset is 2027-06-30. By then the drain step has run on every supported
  release and can be removed with the `syncQueueItem` schema, the gate's
  name rule can learn to tell a wrapper of `HandoffService` from an engine, and
  the time-billing batch moves to an aggregate `x-openregister-handoff` entry
  once ConductionNL/openregister#16424 ships. If none of this has happened, the
  date is moved here with the reason.
- This ADR follows company ADR-022 (apps consume OpenRegister abstractions),
  ADR-045 and ADR-051; it adds no exception to them.
