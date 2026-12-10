# Tasks: task-templates-admin

## 1. Admin section

- [x] 1.1 `taskTemplateAdmin`: the record-template URL, a template to the form and back (public, `pipelinq`/`crmTask`, only filled values), the form's problem, what a template fills in, in words
  - Spec ref: specs/callback-management/spec.md (REQ-TTA-001)
  - Files: src/services/taskTemplateAdmin.js
  - Test: tests/vitest/taskTemplateAdmin.spec.js
- [x] 1.2 Taaksjablonen on Algemeen after Eigen klantvelden (board PqAdmin), administrators only: table, add/edit form, delete with confirmation; l10n
  - Files: src/views/settings/TaskTemplateSettings.vue, src/views/settings/tabs/GeneralTab.vue, l10n/source/*.json (+ generated l10n/*)
  - Test: tests/vitest/taskTemplateSettings.spec.js, tests/vitest/adminSettingsLogic.spec.js, tests/vitest/adminSettingsMounted.spec.js

## 2. The create dialog

- [x] 2.1 The Tasks page offers the templates on its create dialog (`recordTemplates: true`)
  - Spec ref: specs/callback-management/spec.md (REQ-TTA-002)
  - Files: src/manifest.json
  - Test: tests/vitest/taskTemplateManifest.spec.js

## 3. Tests

- [x] 3.1 e2e spec from the scenarios: 4/4 green live (8/8 with --repeat-each=2), live lane
  - Files: tests/e2e/spec-coverage/task-templates-admin.spec.ts

## 4. Follow-ups (other repos first)

- [ ] 4.1 Term "termijn 2 werkdagen": a relative deadline value in OpenRegister record templates, filled on apply in nextcloud-vue's create dialog
  - Spec ref: specs/callback-management/spec.md (REQ-TTA-003)
  - nextcloud-vue#3444: a template value `@today±Nd` / `@today±Nwd` becomes a date on a date/datetime field when picked (OpenRegister needs nothing: record template `values` is free JSON)
  - Files: src/services/recordTemplateAdmin.js (toForm/toValue/pattern per field), src/services/taskTemplateAdmin.js (deadline as term), src/views/settings/TaskTemplateSettings.vue, l10n/source/en.json, l10n/source/nl.json (+ generated l10n/nl.js)
  - Test: tests/vitest/taskTemplateAdmin.spec.js, tests/vitest/taskTemplateSettings.spec.js
  - pipelinq pins @conduction/nextcloud-vue 2.312.0-dev.101 (carries #3444; exact pin, a caret range resolves to the older stable 2.312.2). Live check of the filled deadline is done with 4.2's
- [ ] 4.2 "Gebruikt, 30 dagen" and the "0 keer, nog nodig?" label: the create dialog records which template a record started from (nextcloud-vue + OpenRegister), pipelinq counts per template
  - Spec ref: specs/callback-management/spec.md (REQ-TTA-004)
  - nextcloud-vue#3445: a property marked `x-openregister-record-template` receives the picked template's id (OpenRegister needs nothing: the count is a crmTask list search)
  - Files: lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzz-task-record-template.json (crmTask 1.3.0 -> 1.4.0, recordTemplate), src/services/taskTemplateAdmin.js (usesRequest, usesOf), src/components/admin/RecordTemplateSection.vue (loaded event), src/views/settings/TaskTemplateSettings.vue (Used, 30 days), l10n/source/en.json, l10n/source/nl.json (+ generated l10n/nl.js)
  - Test: tests/vitest/taskTemplateAdmin.spec.js, tests/vitest/taskTemplateSettings.spec.js
  - Ticked once pipelinq runs on a nextcloud-vue -dev release that carries #3445, checked live (a task started from a template counts)
- [x] 4.3 Live check on the admin page against board PqAdmin Taaksjablonen (live lane): add a template, pick it on Plan a callback, delete it. Found live: the table overflowed its card (Edit/Delete outside it); fixed, with a fit check in the spec
