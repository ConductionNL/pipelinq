# Tasks: request-templates-admin

## 1. Shared record templates

- [x] 1.1 `recordTemplateAdmin.js`: the record-template logic for any kind of template (URL, list, form, checks, body, `templateKind`); task templates use it
  - Spec ref: specs/request-management/spec.md (REQ-RTA-001)
  - Files: src/services/recordTemplateAdmin.js, src/services/taskTemplateAdmin.js
  - Test: tests/vitest/recordTemplateAdmin.spec.js, tests/vitest/taskTemplateAdmin.spec.js
- [x] 1.2 `RecordTemplateSection`: the template section (table with the kind's columns, add/edit form, delete with confirmation); Taaksjablonen uses it
  - Files: src/components/admin/RecordTemplateSection.vue, src/views/settings/TaskTemplateSettings.vue
  - Test: tests/vitest/taskTemplateSettings.spec.js, tests/vitest/requestTemplateSettings.spec.js

## 2. Verzoeksjablonen

- [x] 2.1 `requestTemplateAdmin.js`: ticket templates, the checks, filling a form without touching what the agent changed, the title placeholder, the list of words
  - Files: src/services/requestTemplateAdmin.js
  - Test: tests/vitest/requestTemplateAdmin.spec.js
- [x] 2.2 Verzoeksjablonen on Algemeen after Taaksjablonen (board PqAdmin), administrators only: Naam, Titel, Categorie, Prioriteit/kanaal/pijplijn; l10n
  - Files: src/views/settings/RequestTemplateSettings.vue, src/views/settings/tabs/GeneralTab.vue, l10n/source/*.json (+ generated l10n/*)
  - Test: tests/vitest/requestTemplateSettings.spec.js, tests/vitest/adminSettingsLogic.spec.js, tests/vitest/adminSettingsMounted.spec.js

## 3. New request

- [x] 3.1 The Sjabloon select on New request (board PqNewRequest): "No template" first, fills what the agent did not change, the note
  - Spec ref: specs/request-management/spec.md (REQ-RTA-002)
  - Files: src/views/requests/RequestForm.vue
  - Test: tests/vitest/requestFormTemplate.spec.js

## 4. Tests and checks

- [x] 4.1 e2e spec from the scenarios: 3/3 green live (6/6 with --repeat-each=2), live lane
  - Files: tests/e2e/spec-coverage/request-templates-admin.spec.ts
- [x] 4.2 Live check against boards PqAdmin Verzoeksjablonen and PqNewRequest Sjabloon (live lane). Found live: the five-column table overflowed its half-width card (Delete outside it); the shared section now wraps and keeps the row actions inside, with a fit check in the spec
