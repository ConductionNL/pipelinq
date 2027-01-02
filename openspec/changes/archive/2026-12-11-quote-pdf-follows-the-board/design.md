# Design: quote-pdf-follows-the-board

## Context

- Versturen on a lead: `QuoteController::send` -> `QuoteSender::send` -> `FilinqLetterAdapter::renderInto(templateId, dataRefs, output{filename, adHocData, targetPath})`. filinq renders the chosen template (namespace `pipelinq`) with the records in `dataRefs` (lead, contact, client) and `adHocData` (today: `quote{number,date,validUntil,recipient}`, `totals`, `lines`).
- The lead's `salesQuote` (schema in `lib/Settings/register.d/97-quotes.json`) carries `title`, `version`, `assignee`, `paymentTerm`, `expiresAt`, `subtotal`, `vatAmount`, `total`. Versturen today numbers a new quote from the lead's lines and does not read it.
- The administration's details already exist as app config `receipt_company_*` (name, street, postcode, city, phone, email, website, vat, kvk; setup wizard organisation step, `ReceiptService`). There is no IBAN key.
- Board zuidwaard/DocOfferte is the canon (two A4 pages). The zuidwaard set's static `Offerte OFF-2026-0141.pdf` (pipelinq#4967) is that board printed, and is the visual reference for a live check.

## Decisions

**D1. Data, not layout, lives in pipelinq.** pipelinq only widens `adHocData`; the layout and the prose are the filinq template's. A deployment that wants other prose edits the template, not code (procedures are configuration).

**D2. The lead's open salesQuote feeds the metadata.** When the lead has a salesQuote in status `draft` (the board's "Concept"; the highest version if several), else one in status `sent` (sending again, as on Ahmed's lead in the zuidwaard set), Versturen reads `title`, `version` (default 1), `paymentTerm` and `assignee` from it; without one, title = the lead's title, version 1, no term, adviser = the lead's assignee. Lines and totals keep coming from the lead's lines as today (REQ-QSLICE-002/003 unchanged).

**D3. Instalments are parsed, not stored.** `paymentTerm` is free text on the schema. A term matching `N% <moment>` items separated by `,` or ` en `, with percentages adding up to 100, becomes `instalments: [{percent, moment, amount}]`, amounts in cents rounded half-up, the last one taking the remainder so they add up to `totals.totalInclVat`. Anything else: `instalments: []` and `paymentTermText` carries the text, so the template prints it as a sentence.

**D4. Sender block.** `sender: {name, street, postcodeCity, phone, email, website, kvk, vatNumber, iban}` from `receipt_company_*`, with `receipt_company_address` (one-line override) winning over street/postcode/city as the receipt does. New key `receipt_company_iban`, validated as an IBAN (mod-97) on save, edited beside KVK and btw-nummer in the organisation block. Keys with an empty value are omitted from `sender`.

**D5. Default template.** pipelinq ships `quote-default` (namespace `pipelinq`) in the DocOfferte layout with neutral English-keyed prose (translated through the template's own language), installed when filinq is present, never overwriting an edited copy. The zuidwaard set ships `quote-zuidwaard` with the board's Dutch prose, logo, emblem and theme `zuidwaard`, and makes it the set's default quote template.

**D6. Recipient address.** `recipient.address` = the client's (or contact's) postal address lines when readable; `recipient.salutationName` = the contact's first name (board: "Beste Ahmed"), else the client's name.

## Risks

- filinq template syntax and its theme/token support decide how far the layout reaches. If filinq cannot place a page-2 emblem or a per-page accent line, file that as a filinq dependency (UNBLOCK) rather than drawing it in pipelinq.
- Parsing free text: the parser only accepts the strict form and otherwise falls back to text, so no amount is ever invented.
