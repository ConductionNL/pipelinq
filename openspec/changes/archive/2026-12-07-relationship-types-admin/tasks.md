# Tasks: relationship-types-admin

## 1. Types as configuration

- [x] 1.1 `relationship_types` app-config key (JSON, empty = shipped defaults); a malformed value is refused on save
  - Spec ref: specs/contact-relationship-mapping/spec.md
  - Files: lib/Service/SettingsService.php
  - Test: tests/Unit/Service/SettingsServiceRelationshipTypesTest.php
- [x] 1.2 `RelationshipTypes` reads the configured list (inverse, end kinds), falls back to the shipped defaults when empty or malformed
  - Files: lib/Service/Relationship/RelationshipTypes.php
  - Test: tests/Unit/Service/Relationship/RelationshipTypesTest.php, tests/Unit/Listener/RelationshipEndsGuardTest.php (existing, still green)
- [x] 1.3 One JS module for the shipped defaults, parsing, pairs, add, relabel, remove; its shipped list is checked against the PHP one
  - Files: src/services/relationshipTypes.js
  - Test: tests/vitest/relationshipTypes.spec.js

## 2. Admin section

- [x] 2.1 Relatietypen section on Algemeen (board PqAdmin): Type, Omgekeerd, Tussen, Bewerken; add row; edit relabels; delete refused while in use
  - Files: src/views/settings/RelationshipTypeSettings.vue, src/views/settings/tabs/GeneralTab.vue, l10n/source/*.json (+ generated l10n/*.js)
  - Test: tests/vitest/relationshipTypeSettings.spec.js; adminSettingsLogic/adminSettingsMounted stub the new section

## 3. Picker reads the configuration

- [x] 3.1 `ContactRelationships` offers the configured types
  - Files: src/components/ContactRelationships.vue
  - Test: tests/vitest/contactRelationshipsMounted.spec.js, contactRelationshipsSave.spec.js, relationshipsProspectsAndArticles.spec.js (existing, still green with the settings store mocked)
