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
- [ ] 4.2 "Gebruikt, 30 dagen" and the "0 keer, nog nodig?" label: the create dialog records which template a record started from (nextcloud-vue + OpenRegister), pipelinq counts per template
- [x] 4.3 Live check on the admin page against board PqAdmin Taaksjablonen (live lane): add a template, pick it on Plan a callback, delete it. Found live: the table overflowed its card (Edit/Delete outside it); fixed, with a fit check in the spec
