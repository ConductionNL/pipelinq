# Tasks: sla-policy-admin

## 1. History on the policy

- [x] 1.1 `slaPolicy.history` in the register (entries: at, actor, actorName, justification, changes)
  - Spec ref: specs/sla-engine-and-escalation/spec.md
  - Files: lib/Settings/register.d/55-sla-engine.json
  - Test: tests/Unit/Settings/SlaPolicyHistorySchemaTest.php
- [x] 1.2 The changes between the stored and the submitted policy, and the history with one new entry (newest 50 kept)
  - Files: lib/Service/Sla/SlaPolicyHistory.php
  - Test: tests/Unit/Service/Sla/SlaPolicyHistoryTest.php
- [x] 1.3 `POST/PUT /api/sla/policies` write the entry; a sent history is not stored
  - Files: lib/Controller/SlaPolicyController.php, lib/Service/Sla/SlaPolicyChange.php
  - Test: tests/Unit/Controller/SlaPolicyControllerHistoryTest.php

## 2. Admin section

- [x] 2.1 SLA-beleid on Algemeen (board PqAdmin): the policies in words, Bewerken with the named change and the required reason, the history
  - Files: src/views/settings/SlaPolicySettings.vue, src/services/slaPolicies.js, src/views/settings/tabs/GeneralTab.vue, l10n
  - Test: tests/vitest/slaPolicies.spec.js, tests/vitest/slaPolicySettings.spec.js

## 3. Live

- [x] 3.1 Live check on the admin page against board PqAdmin SLA-beleid (live lane)
  - Checked 8 Dec 2026 on a sandbox Nextcloud 34.0.6 + PostgreSQL 16, pipelinq development 805af215, OpenRegister main, in Dutch: the policies in words (Urgent: 1 werkuur, 8 werkuren, teamleider bij 50%, manager bij 80%), the section between Schattingsschalen and Feestdagenkalender, "Je wijzigt Standaard: oplossing van 40 naar 32 werkuren.", Opslaan without a reason sends nothing and says "Een reden is verplicht om het SLA-beleid te wijzigen", a saved change heads the history with date, who, change and reason and survives a reload (17/17 checks).
  - Fixed on the way: the table ran under the Feestdagenkalender card so no Bewerken button could be clicked (it now wraps, and scrolls inside its own card when the column is too narrow); a first save read "hernoemd van {from}" (now "aangemaakt"); a change in one unit names it once ("van 40 naar 32 werkuren", as the board); the history heading was larger than the section title.
  - Test: tests/e2e/sla-policy-admin.spec.ts
