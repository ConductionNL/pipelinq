---
status: done
---

# POS NL BTW Engine

**Status**: done
**Capability**: pos-nl-btw-engine
**Schema.org mapping**: `schema:Order` (posTransaction), `schema:OrderItem` (posTransactionLine)

**OpenSpec changes**:
- `pos-nl-btw-engine` (archived 2026-05-31) — Dutch BTW engine on top of pos-transaction-core: per-rate `invoiceBreakdown` (GL split with Dutch descriptions) for shillinq, end-to-end tax-inclusive vs tax-exclusive computation (`priceMode`, not display-only), `GET /api/pos-transactions/tax-report` compliance endpoint, `TaxBreakdownCard.vue` (tax summary + invoice breakdown), price-mode toggle, mixed-rate seeds, PHPUnit + nl/en i18n.

**Feature tier:** P0-must
**Demand evidence:** 12/13 competitors
**Dependencies:** pos-transaction-core must be deployed first

---

## Purpose

Provide a server-side Dutch BTW (VAT) computation engine on top of pos-transaction-core: per-rate `taxBreakdown`/`invoiceBreakdown` (GL split with Dutch descriptions) for shillinq, end-to-end tax-inclusive vs tax-exclusive computation (`priceMode`, not display-only), a `GET /api/pos-transactions/tax-report` compliance endpoint, and a CloudEvent payload shillinq consumes for its general ledger.

## Requirements

### Requirement: REQ-BTW-001: Per-Item Tax Rate Selection

The system MUST allow each line item on a POS transaction to carry its own tax rate (0%, 9%, or 21%).

#### Scenario: Pre-fill tax rate from product catalog
@e2e exclude covered by tests/vitest/posLineItemRow.spec.js 'picking a product copies its name, price and tax rate and emits the line' and 'picking a tax rate emits it, clearing it falls back to 21%' (vitest): picking a product with taxRate 9 emits the line with taxRate 9; the rate dropdown offers 0%, 9% and 21% and a picked rate overrides it.

- GIVEN a product in the catalog with `taxRate: 9`
- WHEN the cashier adds that product to a transaction via the product picker
- THEN the new `posTransactionLine` MUST be created with `taxRate: 9` pre-filled from `product.taxRate`
- AND the cashier MAY override the tax rate manually via a dropdown or input field
- AND common options (0%, 9%, 21%) MUST be available in the dropdown

#### Scenario: Manual tax rate override for unmapped items
@e2e exclude covered by PosTransactionServiceTest::testAFreeTextLineKeepsItsChosenRateAndDefaultsTo21 (phpunit): a free-text line keeps its chosen 9% rate and a line without a rate is priced at 21%.

- GIVEN a free-text line item (no product reference)
- WHEN the cashier types a description and sets `taxRate: 9` before confirming
- THEN the `posTransactionLine` MUST be created with the chosen `taxRate`
- AND the default MUST be 21% if no override is specified

#### Scenario: Tax rate persists across edits
@e2e exclude covered by PosTransactionServiceTest::testEditingQuantityOrDiscountKeepsTheRate (phpunit): repricing a 9% line after a quantity and discount change keeps taxRate 9 and recomputes taxAmount 4.86 with it.

- GIVEN a line item with `taxRate: 9`
- WHEN the cashier edits the quantity or discount on that line
- THEN `taxRate` MUST NOT change
- AND `taxAmount` MUST be recomputed using the existing `taxRate`

---

### Requirement: REQ-BTW-002: Tax Breakdown Grouped by Rate

The system MUST compute and display a transaction-level `taxBreakdown` array that groups tax
liability by rate.

#### Scenario: Compute tax breakdown on transaction confirmation
@e2e exclude covered by PosTransactionServiceCoverageTest::testRecalculateTotalsStoresTheBreakdownSortedByRate (phpunit): recalculateTotals stores taxBreakdown [9: 50/4.50, 21: 100/21.00] sorted by rate, totalTax 25.50 and total 175.50 on the sale.

- GIVEN a transaction with lines at 9% (base €50, tax €4.50) and 21% (base €100, tax €21.00)
- WHEN the cashier clicks "Bevestigen"
- THEN `PosTransactionService::recalculateTotals()` MUST compute:
  ```json
  {
    "taxBreakdown": [
      { "rate": 9, "base": 50.00, "tax": 4.50 },
      { "rate": 21, "base": 100.00, "tax": 21.00 }
    ],
    "totalTax": 25.50,
    "total": 175.50
  }
  ```
- AND `taxBreakdown` MUST be sorted by rate ascending (0, 9, 21)
- AND the transaction MUST be persisted with these computed fields

#### Scenario: Zero-rated items (0% VAT) appear in breakdown
@e2e exclude covered by PosTransactionServiceTest::testComputeTotalsIncludesZeroRate (phpunit): a 25.00 line at 0% appears as {rate 0, base 25.00, tax 0.00}, sorted first.

- GIVEN a transaction with one line at 0% (base €25, tax €0)
- WHEN the totals are computed
- THEN `taxBreakdown` MUST include `{ "rate": 0, "base": 25.00, "tax": 0.00 }`

#### Scenario: Breakdown updates on every line change (draft mode)

- GIVEN a transaction in `draft` status with lines at 9% and 21%
- WHEN the cashier adds a new line at 9%
- THEN the totals panel MUST immediately show the updated `taxBreakdown` with the new 9% base and tax
- AND the update MUST occur without saving (real-time calculation in Vue component)

---

### Requirement: REQ-BTW-003: Invoice Breakdown for GL Posting

The system MUST generate an `invoiceBreakdown` array on `posTransaction` that shillinq can consume
to post separate GL journal entries per tax rate.

#### Scenario: Invoice breakdown includes description for GL posting
@e2e exclude covered by PosTransactionServiceTest::testComputeTotalsBuildsInvoiceBreakdown (phpunit): lines at 9% and 21% give an invoiceBreakdown of two rows, 9% base 50.00 tax 4.50 and 21%, each with its Dutch GL description ('Verlaagd tarief (9%)', 'Standaardtarief (21%)').

- GIVEN a transaction with lines at 9% and 21%
- WHEN the transaction is confirmed
- THEN `invoiceBreakdown` MUST be computed as:
  ```json
  {
    "invoiceBreakdown": [
      { "rate": 9, "base": 50.00, "tax": 4.50, "description": "Reduced VAT (9%)" },
      { "rate": 21, "base": 100.00, "tax": 21.00, "description": "Standard VAT (21%)" }
    ]
  }
  ```
- AND the description MUST be human-readable Dutch text for GL reference

#### Scenario: Shillinq consumes invoiceBreakdown for multi-line posting

- GIVEN shillinq is subscribed to `pipelinq.PosTransaction.confirmed` events
- WHEN shillinq receives an event with `invoiceBreakdown: [{rate: 9, ...}, {rate: 21, ...}]`
- THEN shillinq MUST post two separate GL lines (one per tax rate)
- AND each line MUST use `base` for the net amount and `tax` for the VAT debit/credit

---

### Requirement: REQ-BTW-004: Price Mode Display (Inclusive vs Exclusive)

The system MUST support labeling transactions as tax-inclusive or tax-exclusive for receipt display.

#### Scenario: Set price mode at transaction level
@e2e exclude covered by tests/vitest/posTotalsSummary.spec.js 'reads a sale without a price mode as excl. VAT, and an incl. sale as incl. VAT' (vitest) and PosTransactionServiceTest::testInclusiveAndExclusiveAgreeOnTaxSplit and ::testNormalizePriceModeFallsBackToExclusive (phpunit): the totals widget reads 'Prices incl. VAT' for an incl. sale and 'excl. VAT' without a mode, and the same goods entered inclusive or exclusive give the same net, tax and total. The receipt's own wording is not asserted here.

- GIVEN a transaction in edit mode
- WHEN the cashier sets `priceMode: "incl"` (optional setting)
- THEN receipts and detail views MUST show "€X incl. BTW" instead of "€X ex. BTW"
- AND all **internal calculations** MUST remain unchanged (always use tax-exclusive amounts)

#### Scenario: Default to tax-exclusive display
@e2e exclude covered by tests/vitest/posTotalsSummary.spec.js 'reads a sale without a price mode as excl. VAT, and an incl. sale as incl. VAT' (vitest): the detail view's totals card of a sale without priceMode is labelled 'Prices excl. VAT' and its total carries 'excl. VAT' (nl: 'Prijzen excl. BTW', 'excl. BTW'); only priceMode incl reads incl. VAT

- GIVEN a transaction with no `priceMode` set
- WHEN the detail view is rendered
- THEN amounts MUST default to "€X ex. BTW" (tax-exclusive display)
- AND `priceMode` MUST be `"excl"` or null

---

### Requirement: REQ-BTW-005: Tax Breakdown Display on Detail View

The system MUST render the tax breakdown prominently on the transaction detail view.

#### Scenario: Render TaxBreakdownCard with per-rate summary

- GIVEN a transaction detail is loaded with `taxBreakdown` and `invoiceBreakdown`
- WHEN the detail view is rendered
- THEN a new "Belastingaangifte" (tax summary) card MUST be displayed
- AND it MUST show a table with columns: Rate, Base Amount, Tax Amount, Percentage
- AND rows MUST correspond to `taxBreakdown` entries sorted by rate

#### Scenario: Render invoice breakdown for GL reference
@e2e exclude covered by tests/vitest/posTotalsInvoiceSplit.spec.js 'shows one row per rate with the rate, base, VAT and description, lowest rate first' (vitest): a confirmed sale's invoice split lists each rate with its base, VAT and the rate's description; the table's VAT column is the spec's Tax column

- GIVEN the transaction detail view includes the tax breakdown card
- WHEN viewing a settled or confirmed transaction
- THEN an optional "Factuurverdeling" (invoice breakdown) section MUST be visible
- AND it MUST display per-rate description for GL posting reference
- AND columns MUST include: Rate, Base, Tax, Description (from `invoiceBreakdown`)

#### Scenario: Empty breakdown on draft with no lines
@e2e exclude covered by tests/vitest/posTotalsSummary.spec.js 'shows No items and zero amounts for a draft without lines' (vitest): the totals card of a draft without lines shows 'No items' (nl: 'Geen artikelen') in the tax table and 0,00 for every amount

- GIVEN a transaction in `draft` status with zero line items
- WHEN the detail or form view is displayed
- THEN the tax breakdown card MUST show "Geen artikelen" or similar placeholder
- AND all totals MUST display as €0.00

---

### Requirement: REQ-BTW-006: Recalculation Logic for Mixed-Rate Carts

The system MUST correctly compute tax when a transaction contains items at multiple rates.

#### Scenario: Mixed 9% and 21% items with discounts
@e2e exclude covered by PosTransactionServiceTest::testMixedRateCartWithADiscountMatchesTheWorkedExample (phpunit): the three-line cart gives subtotal 104.99, discountTotal 5.00, breakdown 9: 49.99/4.50 and 21: 55.00/11.55, totalTax 16.05, total 121.04.

- GIVEN a transaction with:
  - Line 1: qty=1, price=€49.99, discount=0%, rate=9% → base €49.99, tax €4.50
  - Line 2: qty=1, price=€50.00, discount=0%, rate=21% → base €50.00, tax €10.50
  - Line 3: qty=1, price=€10.00, discount=50%, rate=21% → base €5.00, tax €1.05
- WHEN totals are recalculated
- THEN:
  - `subtotal = 49.99 + 50.00 + 5.00 = 104.99`
  - `discountTotal = 5.00`
  - `taxBreakdown = [{rate: 9, base: 49.99, tax: 4.50}, {rate: 21, base: 55.00, tax: 11.55}]`
  - `totalTax = 16.05`
  - `total = 104.99 + 16.05 = 121.04`

#### Scenario: Refund preserves tax breakdown
@e2e exclude covered by PosTransactionServiceCoverageTest::testRefundKeepsTheTaxBreakdowns (phpunit): every write refundTransaction makes keeps the sale's taxBreakdown and invoiceBreakdown unchanged.

- GIVEN a settled transaction with `taxBreakdown: [{rate: 9, ...}, {rate: 21, ...}]`
- WHEN the transaction is refunded via `refundTransaction()`
- THEN `taxBreakdown` and `invoiceBreakdown` MUST remain unchanged on the refunded record
- AND shillinq MUST receive the breakdown to post reversing GL entries per rate

---

### Requirement: REQ-BTW-007: Backwards Compatibility (Fallback for Single-Rate)

The system MUST not break existing single-rate transactions (all lines at 21%).

#### Scenario: Legacy transactions show in breakdown
@e2e exclude covered by PosTransactionServiceTest::testALegacySingleRateSaleHasOneRowAndAddingA9PercentLineAddsOne (phpunit): an all-21% sale computes a single {rate 21} breakdown row.

- GIVEN a transaction created before pos-nl-btw-engine with all lines at 21% (default)
- WHEN the transaction detail is viewed
- THEN the tax breakdown MUST show a single row: `{rate: 21, base: X, tax: Y}`
- AND the detail view MUST render without errors

#### Scenario: Add mixed-rate items to existing transaction
@e2e exclude covered by PosTransactionServiceTest::testALegacySingleRateSaleHasOneRowAndAddingA9PercentLineAddsOne (phpunit): adding a 9% line to an all-21% sale gives both rates, the 21% row unchanged, and the right total.

- GIVEN a transaction in `parked` status with only 21% items
- WHEN the cashier resumes it and adds a 9% line item
- THEN the totals MUST recalculate correctly with both rates in the breakdown
- AND no data loss or conversion errors MUST occur

---

### Requirement: The server prices every stored sale line

When a posTransactionLine is created or changed, the system MUST write its `taxAmount` and `lineTotal` from its quantity, unit price, discount and VAT rate, in the price display of its sale, before it is stored. A `taxAmount` or `lineTotal` sent by a client MUST NOT be stored.

#### Scenario: A client sends its own figures
@e2e exclude covered by PosLinePricingListenerTest::testAChangedLineGetsTheServerFiguresInItsSalePriceDisplay (phpunit): a line of 1 x 12.10 at 21% in an incl. sale sent with lineTotal 1 is stored with taxAmount 2.10 and lineTotal 12.10.

- GIVEN a sale with price display incl. VAT
- WHEN a line of 1 x 12,10 at 21% is stored with `lineTotal` 1,00
- THEN the stored line MUST read `taxAmount` 2,10 and `lineTotal` 12,10

### Requirement: The till asks the server to price the open sale

`POST /api/pos-transactions/{id}/recalculate` MUST store the server's figures on every line of a draft or parked sale whose stored figures differ (the price display changed), store the sale's totals and VAT per rate, and return the sale and its lines. It MUST refuse a user who is not the sale's cashier, in the POS group or an admin (403), and a sale that is no longer draft or parked (422).

#### Scenario: The price display is switched
@e2e exclude covered by tests/vitest/posTransactionFormCart.spec.js 'stores the switched price display, then shows the figures the server priced' (vitest) and PosSaleGoldenTest::testSwitchingThePriceDisplayRepricesTheStoredLines (phpunit): switching a draft sale with a 1 x 12.10 line at 21% (line total 14.64) to incl stores the sale with priceMode incl, calls recalculate, and the till then shows line total 12.10 and sale total 12.10; the server side reprices every stored line to the golden figures of the switched mode

- GIVEN a draft sale with price display excl. VAT and a line of 1 x 12,10 at 21% (line total 14,64)
- WHEN the cashier switches the price display to incl. VAT
- THEN the till MUST store the sale and call recalculate
- AND the line MUST read line total 12,10 and the sale total 12,10

#### Scenario: A confirmed sale is not priced again
@e2e exclude covered by PosCartRepricerTest::testAClosedSaleChangesNothing (phpunit): repricing a confirmed sale throws and saves no line nor totals; PosCartControllerTest::testARefusalKeepsItsStatus maps that refusal to 422.

- GIVEN a confirmed sale
- WHEN recalculate is called for it
- THEN the system MUST answer 422 and change nothing

## CloudEvent Schema

The `pipelinq.PosTransaction.confirmed` event (from pos-transaction-core) is unchanged in format,
but **shillinq consumers MUST be updated** to process the new `invoiceBreakdown` array:

```json
{
  "specversion": "1.0",
  "type": "pipelinq.PosTransaction.confirmed",
  "source": "/apps/pipelinq/pos",
  "id": "{{uuid}}",
  "time": "{{confirmedAt}}",
  "datacontenttype": "application/json",
  "data": {
    "transactionId": "{{uuid}}",
    "reference": "TXN-2026-0001",
    "cashier": "admin",
    "total": 121.04,
    "totalTax": 16.05,
    "taxBreakdown": [
      { "rate": 9, "base": 49.99, "tax": 4.50 },
      { "rate": 21, "base": 55.00, "tax": 11.55 }
    ],
    "invoiceBreakdown": [
      { "rate": 9, "base": 49.99, "tax": 4.50, "description": "Reduced VAT (9%)" },
      { "rate": 21, "base": 55.00, "tax": 11.55, "description": "Standard VAT (21%)" }
    ],
    "confirmedAt": "2026-05-21T10:15:00+02:00"
  }
}
```

Shillinq's `CloudEventConsumer` handler MUST iterate `invoiceBreakdown` and post **one GL debit line per rate**
(instead of a single 21% VAT line), for accurate VAT reporting by rate.
