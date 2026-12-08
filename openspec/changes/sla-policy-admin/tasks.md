# Tasks: sla-policy-admin

## 1. History on the policy

- [ ] 1.1 `slaPolicy.history` in the register (entries: at, actor, actorName, justification, changes)
  - Spec ref: specs/sla-engine-and-escalation/spec.md
  - Files: lib/Settings/register.d/55-sla-engine.json
  - Test: tests/Unit/Settings/SlaPolicyHistorySchemaTest.php
- [ ] 1.2 The changes between the stored and the submitted policy, and the history with one new entry (newest 50 kept)
  - Files: lib/Service/Sla/SlaPolicyHistory.php
  - Test: tests/Unit/Service/Sla/SlaPolicyHistoryTest.php
- [ ] 1.3 `POST/PUT /api/sla/policies` write the entry; a sent history or justification is not stored
  - Files: lib/Controller/SlaPolicyController.php, lib/Service/Sla/SlaPolicyChange.php
  - Test: tests/Unit/Controller/SlaPolicyControllerHistoryTest.php

## 2. Admin section

- [ ] 2.1 SLA-beleid on Algemeen (board PqAdmin): the policies in words, Bewerken with the named change and the required reason, the history
  - Files: src/views/settings/SlaPolicySettings.vue, src/services/slaPolicies.js, src/views/settings/tabs/GeneralTab.vue, l10n
  - Test: tests/vitest/slaPolicies.spec.js, tests/vitest/slaPolicySettings.spec.js

## 3. Live

- [ ] 3.1 Live check on the admin page against board PqAdmin SLA-beleid (live lane)
