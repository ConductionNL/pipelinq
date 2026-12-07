# Tasks: pipeline-value-drop-alert

## 1. Drop alert

- [x] 1.1 `alert_pipeline_drop_percent` app-config key (empty = off, whole number 1-100); anything else refused on save, stored value kept
  - Spec ref: specs/prometheus-metrics/spec.md
  - Files: lib/Service/SettingsService.php, lib/Service/Alert/PipelineValueDropAlert.php
  - Test: tests/Unit/Service/SettingsServiceDropThresholdTest.php, tests/Unit/Service/Alert/PipelineValueDropAlertTest.php
- [x] 1.2 Once a day: read the open pipeline value, keep it, compare with yesterday's and notify every admin at a drop of the threshold or more
  - Files: lib/Service/Alert/PipelineValueDropAlert.php, lib/Service/Alert/OpenPipelineValue.php
  - Test: tests/Unit/Service/Alert/PipelineValueDropAlertTest.php, tests/Unit/Service/Alert/OpenPipelineValueTest.php
- [x] 1.3 Hourly background job runs the check
  - Files: lib/BackgroundJob/PipelineValueDropJob.php, appinfo/info.xml
  - Test: tests/Unit/BackgroundJob/PipelineValueDropJobTest.php
- [x] 1.4 Notification text as the board's sample (thousands grouped per language), opens the pipeline page
  - Files: lib/Notification/Notifier.php, l10n/source/*.json (+ generated l10n/*)
  - Test: tests/Unit/Notification/NotifierPipelineValueDropTest.php

## 2. Admin section

- [x] 2.1 Waarschuwingsdrempels on Algemeen (board PqAdmin): drop threshold field, hint, "Zo leest de melding" sample; administrators only
  - Files: src/views/settings/adminSections.json, src/views/settings/tabs/GeneralTab.vue, l10n/source/*.json
  - Test: tests/vitest/warningThresholds.spec.js, tests/vitest/adminSections.spec.js
