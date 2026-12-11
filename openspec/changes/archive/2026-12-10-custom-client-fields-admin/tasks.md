# Tasks: custom-client-fields-admin

## 1. The fields

- [x] 1.1 `ClientCustomFields`: key from the label, refusals (type, length, options, a key the schema already uses), a broken stored value reads as no fields, the schema property per type, merging the fields into the client schema's properties
  - Spec ref: specs/client-management/spec.md (REQ-CCF-001, REQ-CCF-002)
  - Files: lib/Service/ClientFields/ClientCustomFields.php
  - Test: tests/Unit/Service/ClientFields/ClientCustomFieldsTest.php
- [x] 1.2 A re-import of the register keeps the stored fields on the client schema
  - Files: lib/Service/ConfigFileLoaderService.php
  - Test: tests/Unit/Service/ConfigFileLoaderServiceTest.php (testTheStoredClientFieldsSurviveAnImport)

## 2. Saving

- [x] 2.1 `ClientCustomFieldService`: list, add, edit (key kept), usage count, delete (schema first, then the stored list; 503 when the schema cannot be saved, nothing stored), queue the purge
  - Files: lib/Service/ClientFields/ClientCustomFieldService.php, lib/Service/ClientFields/ClientCustomFieldException.php, lib/Kernel/Contracts/ClientCustomFieldServiceInterface.php, lib/Service/ContractBindings.php, lib/BackgroundJob/ClientCustomFieldPurgeJob.php
  - Test: tests/Unit/Service/ClientFields/ClientCustomFieldServiceTest.php, tests/Unit/BackgroundJob/ClientCustomFieldPurgeJobTest.php
- [x] 2.2 `GET/POST /api/settings/client-fields`, `PUT/DELETE /api/settings/client-fields/{key}`, `GET /api/settings/client-fields/{key}/usage` (admin only)
  - Files: lib/Controller/ClientCustomFieldController.php, appinfo/routes.php, openapi.json
  - Test: tests/Unit/Controller/ClientCustomFieldControllerTest.php

## 3. The page

- [x] 3.1 Eigen klantvelden on Algemeen after Relatietypen (board PqAdmin): table Veld / Type / Bijzonderheden, add and edit form, delete confirmation naming the clients that lose their value
  - Files: src/views/settings/ClientCustomFieldSettings.vue, src/views/settings/tabs/GeneralTab.vue, src/services/clientCustomFieldAdmin.js, l10n/source/*.json (+ generated l10n/nl.js, l10n/nl.json)
  - Test: tests/vitest/clientCustomFieldAdmin.spec.js, tests/vitest/clientCustomFieldSettings.spec.js
- [x] 3.2 e2e spec from the scenarios: run live 2026-12-08 (NC 34.0.6, PostgreSQL 16, OpenRegister main), 4/4 green; the schema is looked up through the pipelinq register (OpenRegister's schema list ignores `slug`), test clients carry the required `contactsUid`, and a choice row must fit its card
  - Files: tests/e2e/spec-coverage/custom-client-fields-admin.spec.ts

## 4. Open

- [x] 4.1 Live check on the admin page against board PqAdmin Eigen klantvelden (live lane): add a field, see it on the client form and detail page, delete it and see the count
  - Checked live 2026-12-08: a choice added in the admin UI lands in the client schema, shows on the client detail page with its value and under More details on the New client form, and delete names the clients with a value (2) and removes it from the schema. Found and fixed: the settings page's white-space: nowrap pushed the table past its card, so Edit and Delete sat under the Pipelines card
  - Files: src/views/settings/ClientCustomFieldSettings.vue
