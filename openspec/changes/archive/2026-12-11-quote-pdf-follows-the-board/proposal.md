---
kind: code
depends_on: []
---

# Proposal: quote-pdf-follows-the-board

Board **zuidwaard/DocOfferte** (design-system `preview/screens/boards/zuidwaard-DocOfferte.html`, canon since design-system 8e72c137; demo-business-style NOTE 11 Dec 03:06:52Z) is the document pipelinq makes when a quote is sent (Versturen). The zuidwaard set already ships that document as a static file (pipelinq#4967), but the PDF pipelinq renders itself on Versturen does not look like it: `QuoteSender::templateData()` hands filinq only the number, date, validity, recipient, totals and lines, so a template cannot print the sender block, the adviser, the version, the two payment instalments or the footer with KVK, btw-nummer and IBAN, and there is no template that carries the board's layout and prose.

## What changes

1. **Richer template data** (`QuoteSender::templateData`): beside what it carries today, the quote's `version`, `title`, `adviser` (the lead's assignee, display name), the recipient's salutation name and postal address, the lines' second line (`description` under the name), the VAT label per rate, and `instalments`: the quote's `paymentTerm` ("30% bij opdracht, 70% na oplevering") parsed into `{percent, moment, amount}` rows whose amounts add up to the total (the last instalment takes the rounding cent). A term that does not parse is passed as text only.
2. **The sender from the administration's settings**: `sender` = name, street, postcode + city, phone, email, website, KVK, btw-nummer and IBAN, read from the existing `receipt_company_*` settings (the setup wizard's organisation step) plus one new key `receipt_company_iban`, shown and saved in the same organisation block. Empty values are left out, never printed as a blank label.
3. **Prose is configuration**: the salutation and opening, the 'Zo gaat het na je akkoord' steps and the 'Garantie en voorwaarden' paragraphs come from the quote type's filinq template (namespace `pipelinq`), not from code. pipelinq ships one default quote template in that layout with neutral prose; the zuidwaard example set ships its own with the board's prose.
4. **Layout from the board**: lines table, subtotal / btw line / total, the instalments as panels, validity and version in the meta block; logo with wordmark on page 1 and the emblem on page 2, the theme's accent line at the top of each page, the theme font (Source Sans 3 in the zuidwaard theme). Colours and font come from the theme tokens, not hard-coded.

## Out of scope

The yield panel on page 2 (Wat de panelen opleveren) is set-specific prose in the zuidwaard template, not data pipelinq computes. The signing flow (QuoteSigningRequester) keeps its own document. Regenerating a PDF after edits is the existing 'PDF proposal generation' requirement and stays open.

## Rollback

Revert the template-data and settings commits; filinq keeps rendering whatever template is chosen with the old data, and `receipt_company_iban` is ignored.
