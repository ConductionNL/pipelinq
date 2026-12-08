---
kind: code
depends_on: []
---

# Proposal: quote-settings-admin

The admin page's Algemeen tab draws an **Offertes** section on board PqAdmin (design-system `screens-src/zuiddrecht/PqAdmin.dc.html`, section `pq-s-quote`): Nummerformaat with "Volgende: OFF-2026-0142" under it, Geldig (dagen), Standaard btw-tarief (21%, 9%, 0% vrijgesteld), PDF-map and "Offerte-instellingen opslaan". `product-catalog-quoting` already asks for these settings ("Admin settings for quoting": prefix, expiry days, tax rate, PDF output directory). None is built: the number format is hard-coded in `QuoteNumberSequence` (`OFF-%04d-%04d`), the validity in `QuoteController` and `SendQuoteModal` (30 days), a line without a class always gets the high rate, and filinq chooses the folder (live-pipelinq-5 pixel pass, Open: "PqAdmin Algemeen ... Offertes ... none is built").

## What changes

1. **Four app-config values** (`QuoteSettings`): `quote_number_format`, `quote_valid_days`, `quote_default_vat_class`, `quote_pdf_folder`. The defaults are today's behaviour, so nothing changes until an admin saves. A breaking value is refused on save; a broken stored value falls back to the default.
2. **The quote path reads them**: the number sequence formats with the admin's format; the send endpoint and the send dialog default to the admin's days; a line without a rate or product class takes the default class; the filinq render passes the folder as `options.output.targetPath` (filinq's existing option, checked the same way).
3. **Offertes on Algemeen** (board PqAdmin, the last section before Ondersteuning), with the next number previewed from the counter the settings carry (`quote_number_next_sequence`, read only).

## Out of scope

The other unbuilt Algemeen sections (Eigen klantvelden, sjablonen, Schattingsschalen, SLA-beleid, Feestdagenkalender, Waarschuwingsdrempels, Scorecriteria) are separate changes; the remaining fields of "Admin settings for quoting" that the board does not draw (payment terms, PDF header, logo, acceptance stage) stay open there.

## Rollback

Delete the four app-config keys; the defaults apply again.
