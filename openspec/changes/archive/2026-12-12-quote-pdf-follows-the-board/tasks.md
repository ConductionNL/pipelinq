# Tasks: quote-pdf-follows-the-board

## 1. Template data

- [x] 1.1 `QuoteSender::templateData` carries `quote.title`, `quote.version`, `quote.adviser`, `recipient.salutationName`, `recipient.address`, the lines' `description`, and a VAT label per rate (D2, D6)
  - Spec ref: specs/product-catalog-quoting/spec.md (REQ-QPDF-001)
  - Files: lib/Service/Quote/QuoteSender.php, lib/Service/Quote/QuoteDocumentData.php (new)
  - Test: tests/Unit/Service/Quote/QuoteSenderTest.php, tests/Unit/Service/Quote/QuoteDocumentDataTest.php
- [x] 1.2 Instalments: parse `paymentTerm` into `{percent, moment, amount}` adding up to the total; anything else gives no instalments (D3)
  - Spec ref: specs/product-catalog-quoting/spec.md (REQ-QPDF-002)
  - Files: lib/Service/Quote/PaymentInstalments.php (new)
  - Test: tests/Unit/Service/Quote/PaymentInstalmentsTest.php (30/70 on 4.750 -> 1.425 + 3.325; 30/40/30; 33,33/33,33/33,34 rounding; words, sum != 100 and a part without % -> none)
- [x] 1.3 `templateData` carries `instalments` (PaymentInstalments on the salesQuote's `paymentTerm`) and `paymentTermText` (the term as written), after 1.1 reads the salesQuote
  - Spec ref: specs/product-catalog-quoting/spec.md (REQ-QPDF-002)
  - Files: lib/Service/Quote/QuoteSender.php
  - Test: tests/Unit/Service/Quote/QuoteSenderTest.php

## 2. Sender from the administration's settings

- [x] 2.1 `sender` block from `receipt_company_*`; empty keys omitted; one-line address override wins (D4)
  - Spec ref: specs/product-catalog-quoting/spec.md (REQ-QPDF-003)
  - Files: lib/Service/Quote/QuoteSender.php (or a small QuoteSenderBlock), lib/Service/ReceiptService.php (reuse its address composition)
  - Test: tests/Unit/Service/Quote/QuoteSenderTest.php
- [x] 2.2 New setting `receipt_company_iban` (mod-97 checked on save, refused otherwise), in the organisation block beside KVK and btw-nummer
  - Files: lib/Service/Iban.php (new), lib/Service/SettingsValueGuard.php (admin settings save), lib/Controller/SetupController.php (setup wizard save), lib/Service/SettingsService.php, src/manifest.json (setup step `organisation`, the only place the organisation block is edited), l10n source en + nl
  - Test: tests/Unit/Service/IbanTest.php, tests/Unit/Service/SettingsValueGuardTest.php, tests/Unit/Controller/SetupControllerDismissTest.php, tests/vitest/setupOrganisationIban.spec.js

## 3. Templates (configuration)

- [x] 3.1 Default quote template `quote-default` in the DocOfferte layout, installed in filinq's `pipelinq` namespace when filinq is present; an edited copy is never overwritten (D5)
  - Files: lib/Settings/quote-templates/quote-default.json (template source, mPDF-safe tables, page footer with page x of y), lib/Repair/InstallDefaultQuoteTemplate.php (post-migration + install; creates and publishes only when filinq has no `quote-default`, a lookup error creates nothing)
  - Test: tests/Unit/Repair/InstallDefaultQuoteTemplateTest.php (installs once, keeps an edited copy, no filinq / lookup error writes nothing, only sandbox-allowed tags). Rendered offline through filinq's Twig sandbox policy and mPDF 8.3.2 (filinq's lock): two A4 pages, footer KVK / VAT / IBAN, no IBAN label without one.
- [x] 3.2 zuidwaard set: `quote-zuidwaard` with the board's prose, logo with wordmark on page 1, emblem on page 2, theme accent line, Source Sans 3; the set's default quote template
  - Files: lib/Settings/example-sets/zuidwaard.json (optional filinq `template` object, content verbatim; logo and emblem from design-system preview/screens/assets/zuidwaard inlined as SVG data URIs; the board's sun line; per-page footers; appConfig `quote_default_template` = quote-zuidwaard and the board's sender as `receipt_company_*`, IBAN `NL77 DEMO 0000 0012 00` because the board's NL00 fails the mod-97 check 2.2 enforces), lib/Service/Quote/QuoteSettings.php + SettingsService (`quote_default_template`), FilinqLetterAdapter (lists a template's slug), src/services/quoteSettings.js + SendQuoteModal (picks the default template)
  - Test: tests/Unit/Settings/ZuidwaardExampleSetTest.php, tests/Unit/Service/Letter/FilinqLetterAdapterTest.php, tests/vitest/quoteDefaultTemplate.spec.js. Rendered offline through filinq's Twig sandbox and mPDF 8.3.2: two A4 pages as the board. Source Sans 3 is named in the CSS; mPDF falls back to its sans-serif unless filinq's house style supplies the font (checked live in 4.1).

## 4. Verify

- [x] 4.1 Live (NC 34 + PostgreSQL 16 + OpenRegister + filinq, zuidwaard set): Versturen on Ahmed Benali's lead renders a two-page PDF whose text matches board DocOfferte (number, version, dates, adviser, three lines, subtotal, 'Btw 0%' line, total, instalments 1.425 / 3.325, footer KVK / btw-nummer / IBAN); compared page by page with the set's static `Offerte OFF-2026-0141.pdf`
  - Done (widget-kit-6, 12 Dec): NC 34.0.7 + PostgreSQL 16.15 + OpenRegister main 61e02a11 + filinq development + pipelinq development, `occ openregister:example-set:install zuidwaard`, `POST /api/leads/<Ahmed's lead>/quotes` with quote-zuidwaard (the call Versturen makes): mPDF 8.3.2, two A4 pages, OFFERTENUMMER / VERSIE 1 / DATUM / GELDIG TOT / JE ADVISEUR Joost Hermans, "Beste Ahmed", the three lines with descriptions, Subtotaal € 4.750,00, Btw 0% € 0,00, Totaal € 4.750,00, two instalments € 1.425,00 / € 3.325,00, footer KVK 90614233 / btw-nummer NL000000000B01 / IBAN NL77 DEMO 0000 0012 00 and "pagina 1 van 2"; mailed to a.benali@mail.example. Page by page against the static PDF the differences are data, not template: the number is OFF-2026-0001 (the set leaves `quote_number_next_sequence` at 1 although its quotes run to OFF-2026-0141), the recipient reads "Ahmed Benali" / "2999DB" (the client's stored name and postcode) where the board prints "De heer A. Benali" / "2999 DB", the title and line descriptions are the set's salesQuote and products, and the board's yield table on page 2 is not in the template. The same run found that pipelinq's own install never put `quote-default` in filinq: the repair step ran as Anonymous under `occ app:enable` and OpenRegister refused the create ("User 'Anonymous' does not have permission to 'create' objects in schema 'Document Template'"); it now runs as pipelinq's system account (InstallDefaultQuoteTemplate + test), after which the step installs and publishes it and a quote renders with it.
- [x] 4.2 e2e: a Playwright spec sends a quote on a seeded lead and asserts the PDF text (pdf text extraction), including that an empty IBAN leaves no 'IBAN' label
  - Done (widget-kit-6, 12 Dec): `tests/e2e/quote-pdf.spec.ts` seeds a lead with three 0% lines (€ 4.750), an open salesQuote version 2 with "30% bij opdracht, 70% na oplevering", sets the sender (name, KVK, VAT number, IBAN), sends with `quote-default`, downloads the filed PDF over WebDAV and reads it with pdf.js (`pdfjs-dist` dev dependency): two pages, number, version, the lines, subtotal / VAT 0% / total, € 1,425.00 and € 3,325.00, the footer; a second send with the IBAN cleared has no "IBAN" anywhere. Settings restored, objects and files removed. 1/1, then 2/2 with --repeat-each 2 on the stack above; red with PaymentInstalments returning no parts (fails on the instalments) and red before the repair-step fix (no quote-default).
