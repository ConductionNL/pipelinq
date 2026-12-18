# ADR-004: Two OpenRegister consumers that are named like OpenRegister capabilities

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

Two pipelinq classes match those names while doing what the ADRs ask:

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

A third match, the time-billing handoff service, is NOT covered here (its path
is deliberately not written in this ADR, because gate 23 reads every path an
exception ADR names as covered). It posts its own batch to shillinq's time-intake route instead of running a
declared handoff, so gate 23 is right about it and it stays a finding until it
moves to `x-openregister-handoff`.

## Decision

The two classes above keep their names and are recorded here as consumers of
the OpenRegister capability, not copies of it, for the two gate 23 rows named
in the metadata. Each path is covered for its own row only.

## Consequences

- Gate 23 prints both suppressions on every run, naming this ADR.
- The sunset is 2027-06-30. By then the drain step has run on every supported
  release and can be removed with the `syncQueueItem` schema, and the gate's
  name rule can learn to tell a wrapper of `HandoffService` from an engine. If
  neither has happened, the date is moved here with the reason.
- This ADR follows company ADR-022 (apps consume OpenRegister abstractions),
  ADR-045 and ADR-051; it adds no exception to them.
