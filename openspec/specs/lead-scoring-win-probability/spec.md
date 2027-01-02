---
status: done
---

# Spec: Lead Scoring — Win Probability

**OpenSpec changes**: [lead-scoring-win-probability](../../changes/archive/2026-07-12-lead-scoring-win-probability/) _(archived 2026-07-12)_

## Purpose

Defines a recency-decayed win probability derived on the `lead` schema and surfaced on
the pipeline list and deal detail. `winProbability` is a declarative
`x-openregister-calculations` field (`materialise: false`) equal to the lead's
stage-denormalised `probability` decayed by inactivity — full within 14 days of the
last touch, then stepped down at 30/60 days — so a stalling deal visibly cools on read
with no write. It complements, and does not replace, the existing `qualificationScore`
and `weightedValue` calculations. Surfacing is purely declarative (manifest data
widget + a colour-banded index column reusing the existing `lead-probability` cell
widget) — no service class, no new schema, no PHP (ADR-031/ADR-032, `kind: config`).

**Standards**: Schema.org (`Demand`); industry CRM win-probability consensus (Odoo,
Dolibarr, Salesforce Einstein, Zoho, HubSpot)
**Primary feature tier**: V1

## Requirements

### Requirement: Recency-decayed win probability is derived on every lead


The `lead` schema SHALL declare a `winProbability` calculation
(`x-openregister-calculations`) that yields an integer 0–100. The value SHALL be
the lead's `probability` decayed by inactivity, measured as the whole-day
difference between `@self.updated` and now:

- within 14 days of the last activity: `probability` (no decay)
- older than 14 and up to 30 days: 80% of `probability`
- older than 30 and up to 60 days: 50% of `probability`
- older than 60 days: 25% of `probability`

The calculation SHALL be `materialise: false` so it is recomputed on every read and
requires no write to stay current. It SHALL depend only on single-object inputs
(`@self.updated` and the lead's own `probability`) so it is expressible declaratively
per ADR-031 — the stage's base probability is already denormalised onto the
`probability` field, so no cross-schema join is needed. No service class SHALL be
introduced.

#### Scenario: Fresh lead keeps full probability
@e2e exclude covered by tests/vitest/leadWinProbabilityBands.spec.js 'reads the spec examples: 60% after 3 days is 60, 60% after 45 days is 30, 80% after 90 days is 20' (vitest): the register's winProbability expression gives 60 for probability 60 untouched 3 days
- **WHEN** a lead with `probability: 60` was last updated 3 days ago
- **THEN** its `winProbability` reads 60

#### Scenario: Stalled lead cools
@e2e exclude covered by tests/vitest/leadWinProbabilityBands.spec.js 'reads the spec examples: 60% after 3 days is 60, 60% after 45 days is 30, 80% after 90 days is 20' (vitest): the register's winProbability expression gives 30 for probability 60 untouched 45 days
- **WHEN** a lead with `probability: 60` has not been touched for 45 days
- **THEN** its `winProbability` reads 30 (50% band)

#### Scenario: Long-cold lead reads a quarter
@e2e exclude covered by tests/vitest/leadWinProbabilityBands.spec.js 'reads the spec examples: 60% after 3 days is 60, 60% after 45 days is 30, 80% after 90 days is 20' (vitest): the register's winProbability expression gives 20 for probability 80 untouched 90 days
- **WHEN** a lead with `probability: 80` has not been touched for 90 days
- **THEN** its `winProbability` reads 20 (25% band)

#### Scenario: Zero probability stays zero
@e2e exclude covered by tests/vitest/leadWinProbabilityBands.spec.js 'keeps a zero probability at zero however old the lead is' (vitest): the register's winProbability expression gives 0 for probability 0 at 0 and at 90 days
- **WHEN** a lead has `probability: 0`
- **THEN** `winProbability` reads 0 regardless of age

### Requirement: Win probability is surfaced on the pipeline list and deal detail

The win probability SHALL be visible to a salesperson on the `Leads` index, on the lead page's Deal data and on the pipeline board's lead cards, as boards PqLeads, PqLead and PqPipeline draw it. The index column SHALL be labelled "Win chance" and SHALL show `winProbability` with the shared colour-banded `lead-probability` cell widget; the lead score (`qualificationScore`) SHALL keep a label of its own and SHALL NOT be shown as "Win chance". Because `winProbability` is a calculation with `materialise: false`, each of these pages SHALL request it from OpenRegister with `_extend[]=calculations` through a declared `extend` option on the page, not through page-specific code.

#### Scenario: Deal page shows win probability
@e2e exclude covered by tests/vitest/leadWinProbabilitySurfaces.spec.js::shows winProbability as the win chance in the Deal data and the side card (vitest): the Deal widget includes winProbability, labelled Win chance and read-only, and the side card reads it

- **WHEN** a user opens a lead's detail page
- **THEN** the Deal widget renders `winProbability` as the read-only "Win chance" alongside `value` (the stored `probability` is left out; the stage chance feeds the decay)

#### Scenario: Pipeline list shows a colour-banded win probability column
@e2e exclude covered in part by tests/e2e/spec-coverage/lead-scoring-win-probability.spec.ts ("the Leads index shows the served win chance in the Win chance column", playwright): the Leads index has a Win chance column that shows the lead's served figure. That the cell is drawn with the shared colour-banded widget, so cold deals read distinct from hot ones, is not asserted by this test
- **WHEN** a user views the `Leads` index
- **THEN** a "Win chance" column renders each lead's decayed probability with the shared colour-banded cell widget, so cold deals read visually distinct from hot ones

#### Scenario: A cold lead on the pipeline board
@e2e exclude covered by tests/vitest/leadWinProbabilitySurfaces.spec.js ("shows the decayed win chance of a lead untouched for 45 days, not its stage chance", vitest): the pipeline board card of a lead at 60% shows the served win chance of 30, not the stage's 60. The decay itself is OpenRegister's calculation; the spec's examples (60% after 45 days is 30) are asserted over the served figure by tests/vitest/leadWinProbabilityBands.spec.js
- **GIVEN** a lead with `probability: 60` untouched for 45 days
- **WHEN** a user opens the pipeline board
- **THEN** its card shows a win chance of 30%

#### Scenario: The lead score is not called win chance
@e2e exclude covered by tests/vitest/leadWinProbabilitySurfaces.spec.js 'does not call the lead score win chance' (vitest): the Leads index labels qualificationScore Score, and any Win chance column reads winProbability
- **WHEN** a user views the `Leads` index
- **THEN** no column labelled "Win chance" shows `qualificationScore`

### Requirement: Seed data spans the win-probability bands

The register seed SHALL include representative leads whose `probability` and notes
place them in the hot, warm and cold bands as they age. The decay is keyed on
`@self.updated`, which OpenRegister writes and no client or import may set, so on a
fresh install every seed reads its full probability; the warm and cold seeds reach
their decayed bands only once they have stood still past 14, 30 or 60 days. The
bands themselves are proven against the lead schema's real `winProbability`
expression in the unit suite, not on a fresh install.

#### Scenario: Seed leads read their full probability on a fresh install
@e2e exclude a fresh import stamps every seed's `@self.updated` with the import moment, so the bands cannot be observed until the seeds age; the band boundaries are asserted against the real expression by the unit suite.
- **WHEN** the register seed is imported and the `Leads` index is opened
- **THEN** each seeded open lead's Win chance reads its own probability
