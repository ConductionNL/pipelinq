# Tasks: quote-settings-admin

## 1. Settings

- [x] 1.1 `QuoteSettings`: the four keys with defaults, token formatting, folder with the year, next-counter preview, refusals; broken stored values fall back
  - Spec ref: specs/product-catalog-quoting/spec.md (REQ-QSET-001, REQ-QSET-002)
  - Files: lib/Service/Quote/QuoteSettings.php
  - Test: tests/Unit/Service/Quote/QuoteSettingsTest.php
- [x] 1.2 SettingsService stores the keys, refuses a breaking save (nothing stored), and carries `quote_number_next_sequence`
  - Files: lib/Service/SettingsService.php
  - Test: tests/Unit/Service/SettingsServiceQuoteSettingsTest.php

## 2. The quote path reads them

- [x] 2.1 Number sequence formats with the admin's format
  - Files: lib/Service/QuoteNumberSequence.php, lib/Service/InvoiceSequenceService.php (appConfig protected)
  - Test: tests/Unit/Service/QuoteServiceTest.php (testTheNumberFollowsTheFormat), QuoteNumberSequenceTest.php (existing, still green)
- [x] 2.2 Default validity from the admin's days (endpoint and send dialog)
  - Files: lib/Controller/QuoteController.php, src/services/quotes.js, src/modals/SendQuoteModal.vue
  - Test: tests/Unit/Controller/QuoteControllerTest.php (testTheValidityDate), tests/vitest/quoteSettings.spec.js, tests/vitest/sendQuoteFromLead.spec.js (existing, still green)
- [x] 2.3 A line without a rate or product class takes the default VAT class
  - Files: lib/Service/QuoteService.php
  - Test: tests/Unit/Service/QuoteServiceTest.php (testALineWithoutAClassTakesTheDefaultVatClass)
- [x] 2.4 The PDF goes to the admin's folder (filinq `options.output.targetPath`)
  - Files: lib/Kernel/Contracts/FilinqLetterAdapterInterface.php, lib/Service/Letter/FilinqLetterAdapter.php, lib/Service/Quote/QuoteSender.php
  - Test: tests/Unit/Service/Letter/FilinqLetterAdapterTest.php (testAFolderReachesFilinq), tests/Unit/Service/Quote/QuoteSenderTest.php (testThePdfGoesToTheAdminsFolder)

## 3. Admin section

- [x] 3.1 Offertes on Algemeen (board PqAdmin): Nummerformaat with Volgende, Geldig (dagen), Standaard btw-tarief, PDF-map, Offerte-instellingen opslaan; problems named under the field
  - Files: src/views/settings/QuoteSettings.vue, src/services/quoteSettings.js, src/views/settings/tabs/GeneralTab.vue, l10n/source/*.json (+ generated l10n/*.js, l10n/*.json)
  - Test: tests/vitest/quoteSettings.spec.js; adminSettingsLogic/adminSettingsMounted stub the new section
- [ ] 3.2 Live check on a running Nextcloud with filinq (a quote sent after saving the four settings): not run in this sandbox
