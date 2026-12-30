# pos-display Specification

## Purpose
Makes the point of sale read in the user's own terms: amounts in the setup currency and the user's locale, VAT rate names, menus and titles in the user's language, tenders by their type name, and products with a currency on every price.

## Requirements

### Requirement: POS amounts and labels follow the user

POS amounts SHALL be formatted in the setup currency and the user's own locale. The VAT rate names on screen SHALL be translated (English "Standard rate (21%)", Dutch "Standaardtarief (21%)"); the Dutch GL descriptions stored for bookkeeping stay as they are. The POS menu and page titles SHALL read in the user's language. A tender SHALL show its tender type's name, never its uuid. A product's unit price and cost SHALL show with a currency, and the product's Used on deals table SHALL name the lead.

#### Scenario: VAT split in English
@e2e exclude covered by tests/vitest/posTotals.spec.js 'names the VAT rates in English, not in Dutch' (vitest): rateLabel(21) reads 'Standard rate (21%)' through the catalogue, not the Dutch source

- GIVEN a user whose language is English
- WHEN the user opens a POS transaction with a 21% line
- THEN the invoice split SHALL read "Standard rate (21%)", not "Standaardtarief (21%)"


#### Scenario: Amounts in the setup currency and locale
@e2e exclude covered by tests/vitest/posTotals.spec.js 'follows the setup currency and the user locale (pipelinq-audit-admin-forms-pos)' (vitest): formatEur(1234.5, 'USD', 'en-US') reads "$1,234.50" and the same amount in GBP and en-GB reads "£1,234.50"; the test fails when the formatter stops using the currency style

- GIVEN the setup currency is USD and the user's locale is en-US
- WHEN the POS formats 1234.5
- THEN it SHALL read "$1,234.50"


#### Scenario: Tender type by name
@e2e exclude covered by tests/vitest/posDisplay.spec.js 'shows the tender type name, never its uuid' (vitest): a tender whose type is not in the active list is shown by the name read by id, never by the uuid

- GIVEN a tender whose type is not in the active tender type list
- WHEN the POS transaction detail shows its tenders
- THEN the tender type column SHALL show the type's name, looked up by id


#### Scenario: Product price and deal lines
@e2e exclude covered by tests/vitest/posDisplay.spec.js 'shows prices in a currency' and 'names the lead on the Used on deals table' (vitest): the product page formats unitPrice and cost with objectCurrency, and the Used on deals table resolves its lead column to the lead's title through fkResolve.

- GIVEN a product with a unit price that is used on a deal line
- WHEN a user opens the product
- THEN the unit price SHALL show with a currency
- AND the Used on deals table SHALL show the lead's title


#### Scenario: POS menu in English

- GIVEN a user whose language is English
- WHEN the user opens the POS menu
- THEN it SHALL read Receipts, Returns, Cash drawer and Cash register audit, and a transaction page SHALL be titled Transaction

@e2e tests/e2e/spec-coverage/pipelinq-pos-grouping.spec.ts
