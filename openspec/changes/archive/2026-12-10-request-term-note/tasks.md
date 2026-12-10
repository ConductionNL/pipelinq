# Tasks: request-term-note

## 1. Server

- [x] 1.1 `SlaTerm`: which kind is tracked by policy, the engine's policy and deadlines for a new ticket of the kind, and the answer target
  - Spec ref: specs/sla-engine-and-escalation/spec.md (REQ-RTN-001)
  - Files: lib/Service/Sla/SlaTerm.php
  - Test: tests/Unit/Service/Sla/SlaTermTest.php
- [x] 1.2 `GET /api/sla/term` (CRM staff): the engine's policy and deadlines for a new ticket of the kind; documented in openapi.json
  - Files: lib/Controller/SlaTermController.php, appinfo/routes.php, openapi.json
  - Test: tests/Unit/Controller/SlaTermControllerTest.php

## 2. New request

- [x] 2.1 `requestTerm.js`: the term read, an ISO duration in words (working days on a business calendar), the due day
  - Files: src/services/requestTerm.js
  - Test: tests/vitest/requestTerm.spec.js
- [x] 2.2 The note under New request names the term, read again when the kind changes; the general sentence without one; l10n
  - Files: src/views/requests/RequestForm.vue, l10n/source/*.json (+ generated l10n/*)
  - Test: tests/vitest/requestFormTerm.spec.js

## 3. Tests and checks

- [x] 3.1 e2e spec from the scenarios: 2/2 green live (4/4 with --repeat-each=2), live lane
  - Files: tests/e2e/spec-coverage/request-term-note.spec.ts
- [x] 3.2 Live check against board PqNewRequest with an example-set SLA policy (live lane): with the seeded 'Standaard request-SLA' the note reads "a request is answered within 3 weeks, so by March 9"; a complaint keeps the general sentence. The date is the SLA engine's own deadline (BusinessHoursCalculator counts P3W as 504 business hours); that engine finding is filed separately, the note itself is right
