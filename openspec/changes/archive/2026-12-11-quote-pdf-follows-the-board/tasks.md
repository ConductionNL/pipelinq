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
  - 11 Dec 2026, NC 34.0.7 + PostgreSQL 16, OpenRegister main 0adaa7bb, filinq development d36deb2, pipelinq development 31e65a7, `occ openregister:example-set:install zuidwaard` (filinq template 1 created). Send quote lists Offerte Zuidwaard (quote-zuidwaard, the set's default) and Quote (quote-default). Versturen with quote-zuidwaard: two A4 pages, logo + wordmark, sun line, Offertenummer / Versie 1 / Datum / Geldig tot / Je adviseur Joost Hermans, the three lines with descriptions, Subtotaal 4.750,00, Btw 0%, Totaal 4.750,00, Aanbetaling 30% 1.425,00 and Slotfactuur 70% 3.325,00 with their texts; page 2 emblem header, the four steps with the amounts, garantie, akkoordblok; footers 'KVK ... btw-nummer ... IBAN NL77 DEMO 0000 0012 00' / address line, 'pagina 1 van 2' / 'pagina 2 van 2'. quote-default renders the same data in English. With an empty IBAN the pdf has no 'IBAN'. PUT /api/settings and POST /api/setup/config both answer 400 on 'NL00 DEMO 0000 0012 00' and keep the stored IBAN.
  - Found live and fixed here: the install step was refused by OpenRegister's RBAC (a repair step has no user), so it now writes the template through OpenRegister as the system, as an example set does.
  - Differences from the static pdf, by design: Versturen numbers a new quote (OFF-2026-0001, REQ-QSLICE-002) where the static pdf shows the set's OFF-2026-0141; the title is the set's salesQuote title ('Zonnepanelen Molenstraat 3'); the font is mPDF's DejaVu Sans Condensed because filinq ships no Source Sans 3 (a filinq house-style font, not pipelinq's).
- [x] 4.2 e2e: a Playwright spec sends a quote on a seeded lead and asserts the PDF text (pdf text extraction), including that an empty IBAN leaves no 'IBAN' label
  - tests/e2e/quote-pdf-board.spec.ts: seeds a client, a lead with two lines and a draft salesQuote (title, version 2, 30/70 term), sets the organisation details through PUT /api/settings, sends with `quote-default` and reads the filed pdf over WebDAV with poppler's pdftotext (skips without it, or without filinq and the template): two pages, number, title, version, lines and description, subtotal, VAT 0%, total 3,730.00, instalments 1,119.00 / 2,611.00, footer KVK / VAT / IBAN, 'page 2 of 2'; again with an empty IBAN: no 'IBAN'; and an invalid IBAN answers 400 and keeps the stored one. Settings put back, objects removed. 2/2 green on NC 34.0.7 + PostgreSQL 16 (4/4 with --repeat-each 2).
