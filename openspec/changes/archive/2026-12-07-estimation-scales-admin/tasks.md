# Tasks: estimation-scales-admin

## 1. Server

- [x] 1.1 `EstimationScaleAdmin`: list (scope, then name), create (starts not active, points from a comma list), setActive through `mayActivate()` (409 names the set in the way, 404 unknown id)
  - Spec ref: specs/project-portfolio/spec.md
  - Files: lib/Service/EstimationScaleAdmin.php
  - Test: tests/Unit/Service/EstimationScaleAdminTest.php
- [x] 1.2 Admin-only routes `GET/POST /api/settings/estimation-scales`, `PUT /api/settings/estimation-scales/{id}/active`, documented in openapi.json
  - Files: lib/Controller/EstimationScaleController.php, appinfo/routes.php, openapi.json
  - Test: tests/Unit/Controller/EstimationScaleControllerTest.php

## 2. Admin section

- [x] 2.1 Schattingsschalen on Algemeen (board PqAdmin): table, Set toevoegen row, Activeren/Uitzetten, refusal note; 7 locales
  - Files: src/views/settings/EstimationScaleSettings.vue, src/views/settings/tabs/GeneralTab.vue, l10n/source/*.json (+ generated l10n/*)
  - Test: tests/vitest/estimationScaleSettings.spec.js

