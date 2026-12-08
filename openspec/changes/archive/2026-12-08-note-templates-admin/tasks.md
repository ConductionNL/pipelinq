# Tasks: note-templates-admin

## 1. Templates as configuration

- [x] 1.1 `note_templates` app-config key (JSON, empty = shipped templates); a malformed list is refused on save and the stored value stays
  - Spec ref: specs/entity-notes/spec.md
  - Files: lib/Service/SettingsService.php, lib/Service/Note/NoteTemplates.php
  - Test: tests/Unit/Service/SettingsServiceNoteTemplatesTest.php, tests/Unit/Service/Note/NoteTemplatesTest.php
- [x] 1.2 One JS module for the shipped list, parsing and the add / change / remove operations; its shipped list is checked against the PHP one
  - Files: src/services/noteTemplates.js
  - Test: tests/vitest/noteTemplates.spec.js

## 2. Admin section

- [x] 2.1 Notitiesjablonen section on Algemeen (board PqAdmin): Naam, Voor, Soort notitie, Bewerken / Verwijderen; Sjabloon toevoegen; add / edit form; delete after confirmation
  - Files: src/views/settings/NoteTemplateSettings.vue, src/views/settings/tabs/GeneralTab.vue, l10n/source/en.json, l10n/source/nl.json (+ generated l10n/*.js)
  - Test: tests/vitest/noteTemplateSettings.spec.js

## 3. The note box offers them

- [x] 3.1 `GET /api/note-templates?for=<kind>` for CRM users: the generic templates and the kind's own
  - Files: lib/Controller/NoteTemplateController.php, appinfo/routes.php
  - Test: tests/Unit/Controller/NoteTemplateControllerTest.php
- [x] 3.2 `lead-notes` and `client-notes` point nextcloud-vue's `templateSource` at it
  - Files: src/manifest.json
  - Test: tests/e2e/note-templates.spec.ts (live)
- [x] 3.3 Live check on a running Nextcloud: an admin adds a template on Algemeen, it shows under "Start from a template" on a lead's notes beside the lead and generic ones (not the client one) and fills the note (NC 34 + PostgreSQL 16 + OpenRegister main, tests/e2e/note-templates.spec.ts 2/2)
