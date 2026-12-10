# Tasks: score-criteria-admin

## 1. The criteria

- [x] 1.1 `LeadScoreCriteria`: the seven criteria with the board's defaults, threshold and qualified-from; refusals; a broken stored value reads as the defaults; the JsonLogic expression (dateDiff from now for the close date, `length` for the description)
  - Spec ref: specs/lead-management/spec.md (REQ-LSCORE-004)
  - Files: lib/Service/LeadScore/LeadScoreCriteria.php
  - Test: tests/Unit/Service/LeadScore/LeadScoreCriteriaTest.php
- [x] 1.2 The defaults ship as a register fragment (lead 1.13.0 -> 1.14.0); a re-import keeps a stored set
  - Files: lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzz-lead-score-criteria.json, lib/Service/ConfigFileLoaderService.php
  - Test: LeadScoreCriteriaTest::testTheShippedFragmentCarriesTheDefaults, tests/Unit/Service/ConfigFileLoaderServiceTest.php (testTheStoredLeadScoreCriteriaSurviveAnImport)

## 2. Saving

- [x] 2.1 `LeadScoreCriteriaService`: check, write the calculation on the lead schema, store, queue OpenRegister's recalculation of the open leads; 409 for the description criterion without OpenRegister `length`; 503 when the schema cannot be saved (nothing stored)
  - Files: lib/Service/LeadScore/LeadScoreCriteriaService.php, lib/Service/LeadScore/LeadScoreCriteriaException.php, lib/Kernel/Contracts/LeadScoreCriteriaServiceInterface.php, lib/Service/ContractBindings.php
  - Test: tests/Unit/Service/LeadScore/LeadScoreCriteriaServiceTest.php
- [x] 2.2 `GET`/`PUT /api/settings/lead-score` (admin only); the settings answer carries `lead_score_criteria`
  - Files: lib/Controller/LeadScoreCriteriaController.php, appinfo/routes.php, lib/Service/SettingsService.php
  - Test: tests/Unit/Controller/LeadScoreCriteriaControllerTest.php

## 3. The page

- [x] 3.1 Scorecriteria on Algemeen after Leadbeheer (board PqAdmin): switches, points, threshold, qualified from, "x of 7 on", problems named before saving, what saving did
  - Files: src/views/settings/ScoreCriteriaSettings.vue, src/views/settings/tabs/GeneralTab.vue, src/services/leadScore.js, l10n/source/*.json (+ generated l10n/nl.js, l10n/nl.json)
  - Test: tests/vitest/scoreCriteriaSettings.spec.js, tests/vitest/leadScore.spec.js; adminSettingsLogic/adminSettingsMounted stub the new section
- [x] 3.2 The explanation lists the criteria in force and says when the lead is qualified
  - Files: src/components/leadScore/LeadScoreExplanation.vue, src/services/leadScore.js
  - Test: tests/vitest/leadScoreBadge.spec.js, tests/vitest/leadScore.spec.js (drift test against the shipped fragment)

## 4. Open

- [x] 4.1 OpenRegister `length` operator for the description criterion (OpenRegister PR for the integrator); until it lands, turning the criterion on is refused with 409
  - Landed on OpenRegister main (CalculationEvaluator::OPERATORS carries `length`, evaluated by lengthOf; CalculationEvaluatorTest covers `gt` over `length` of `prop description`). Checked 2026-12-10 against OpenRegister main 0a0023cc: the probe in LeadScoreCriteriaService::openRegisterHasLength() resolves the class and finds `length`, so the 409 no longer fires
- [x] 4.2 Live check on a running Nextcloud: save a set, see the open leads recalculated and the explanation follow it
  - Run 2026-12-08 on a sandbox Nextcloud 34.0.6 (PostgreSQL 16, php -S), OpenRegister main dd10aa88, pipelinq development 9ea8e89c
  - Defaults: open leads scored 65, 10 and 0; a lead set to won scored 55
  - `PUT /api/settings/lead-score` (value 30, value above threshold off, priority 25, qualified from 50) answered `recalculation: queued`; after cron the open leads read 80, 30 and 0, the won lead stayed 55
  - The same set with the description criterion on answered 409 (OpenRegister without `length`, see 4.1)
  - The Leads list's score popover for the 80 lead listed value +30, source +15, close date +10, priority +25, total 80, "Qualified: 50 points or more"
