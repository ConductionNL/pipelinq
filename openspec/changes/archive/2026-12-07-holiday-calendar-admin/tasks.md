# Tasks: holiday-calendar-admin

## 1. Engine and listing

- [x] 1.1 Overrides under `*` apply to every calendar except `none`
  - Spec ref: specs/sla-engine-and-escalation/spec.md
  - Files: lib/Service/HolidayCalendarService.php
  - Test: tests/Unit/Service/HolidayCalendarServiceTest.php
- [x] 1.2 The coming twelve months of the default calendar and the own closing days, named and marked national or own
  - Files: lib/Service/HolidayListing.php
  - Test: tests/Unit/Service/HolidayListingTest.php
- [x] 1.3 `GET /api/settings/holidays`, admin only
  - Files: lib/Controller/HolidayCalendarController.php, appinfo/routes.php
  - Files also: openapi.json (the route documented)
  - Test: tests/Unit/Controller/HolidayCalendarControllerTest.php, tests/Unit/Middleware/Support/OpenApiDocumentTest.php

## 2. Admin section

- [x] 2.1 Feestdagenkalender on Algemeen (board PqAdmin): Nationale kalender select, the coming days with their kind, Sluitingsdag toevoegen, Verwijderen on own days
  - Files: src/views/settings/HolidayCalendarSettings.vue, src/services/holidayOverrides.js, src/views/settings/tabs/GeneralTab.vue, l10n
  - Test: tests/vitest/holidayCalendarSettings.spec.js, tests/vitest/holidayOverrides.spec.js
