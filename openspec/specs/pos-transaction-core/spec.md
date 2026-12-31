---
status: done
---

# POS Transaction Core

**Status**: active
**Capability**: pos-transaction-core
**Schema.org mapping**: `schema:Order` (posTransaction), `schema:OrderItem` (posTransactionLine)

**OpenSpec changes**:
- `pos-transaction-core` (archived 2026-05-31) — Initial: two OR schemas (posTransaction lifecycle draft→parked→confirmed→settled→refunded with per-rate tax breakdown + grand total; posTransactionLine qty/discount/computed tax), PosTransactionService (server-authoritative totals, lifecycle, CloudEvent to shillinq), PosTransactionController, Vue list/detail/cart views.

---

**Feature tier:** P0-must  
**Schema.org mapping:** `schema:Order` (posTransaction), `schema:OrderItem` (posTransactionLine)  
**Demand evidence:** 13/13 competitors

---

## Purpose

Provide the core POS transaction model for Pipelinq: two OpenRegister schemas (`posTransaction` with the draft→parked→confirmed→settled→refunded lifecycle, per-rate tax breakdown and grand total; `posTransactionLine` with qty/discount/computed tax), a server-authoritative PosTransactionService (totals, lifecycle, CloudEvent to shillinq) and PosTransactionController, plus Vue list/detail/cart views.

## Requirements

### Requirement: REQ-POS-001: Transaction Creation (Draft)

The system MUST allow a cashier to open a new POS transaction in `draft` status.

#### Scenario: Create a new draft transaction

- GIVEN a cashier is logged in
- WHEN they navigate to `/pos/new`
- THEN a new posTransaction MUST be created via `objectStore.saveObject('posTransaction', data)`
  with `status: 'draft'`, `cashier` set to the current Nextcloud user UID, and all totals initialised to 0
- AND the cashier MUST be navigated to the transaction form to add line items

#### Scenario: Terminal identifier pre-fill
@e2e exclude server-side pre-fill from app settings on draft creation; covered by PHPUnit

- GIVEN a `terminalId` is configured in app settings
- WHEN a new draft transaction is created
- THEN `terminalId` MUST be pre-filled from settings
- AND the cashier MAY override it manually

---

### Requirement: REQ-POS-002: Line Item Management

The system MUST allow adding, editing, and removing line items on a draft or parked transaction.

#### Scenario: Add a line item from the product catalog
@e2e exclude covered by tests/vitest/posLineItemRow.spec.js 'picking a product copies its name, price and tax rate and emits the line' and 'starts editing from the line, with defaults for what is missing' (vitest): the line takes description, unitPrice and taxRate from the product, quantity defaults to 1 and taxRate to 21; PosTransactionServiceTest::testRecalculateLineComputesTaxAndTotal (phpunit) computes taxAmount and lineTotal

- GIVEN a draft transaction is open in the form
- WHEN the cashier selects a product from the product picker
- THEN a new posTransactionLine MUST be created with `description` from `product.name`,
  `unitPrice` from `product.unitPrice`, and `taxRate` from `product.taxRate` (default 21)
- AND `quantity` MUST default to 1
- AND `taxAmount` and `lineTotal` MUST be computed immediately

#### Scenario: Add a free-text line item (no catalog product)
@e2e exclude covered by tests/vitest/posLineItemRow.spec.js 'a free-text line without a product emits its own description and no product' (vitest): a line row with no product picked emits the typed description, quantity and unit price with product null; PosTransactionServiceTest::testAFreeTextLineKeepsItsChosenRateAndDefaultsTo21 (phpunit) shows the server prices such a line.

- GIVEN the product picker is empty / cleared
- WHEN the cashier types a free-text description and enters quantity and unit price
- THEN a posTransactionLine MUST be created with the free-text description
- AND `product` reference MUST remain null

#### Scenario: Edit quantity on an existing line item
@e2e exclude covered by PosTransactionServiceTest::testRecalculateLineComputesTaxAndTotal (phpunit): 3 x 4.25 at 9% gives taxAmount 1.15 and lineTotal 13.90; tests/vitest/posSaleBoardLook.spec.js 'shows the totals and line total the server worked out, and previews the receipt' (vitest): after a line change the sale is recalculated server-side and the totals panel shows the returned total

- GIVEN a line item with quantity 1 and unitPrice 4.25 and taxRate 9
- WHEN the cashier changes quantity to 3
- THEN `taxAmount` MUST be recomputed as `(3 × 4.25 × 1.00) × 0.09 = 1.15`
- AND `lineTotal` MUST be recomputed as `(3 × 4.25) + 1.15 = 13.90`
- AND the totals panel MUST reflect the updated grand total

#### Scenario: Apply a line-level discount
@e2e exclude covered by PosTransactionServiceTest::testRecalculateLineAppliesDiscount (phpunit): 1 x 54.98 at 21% with a 10% discount gives taxAmount 10.39 and lineTotal 59.87.

- GIVEN a line item with unitPrice 54.98, quantity 1, taxRate 21
- WHEN the cashier sets discount to 10
- THEN `taxAmount` MUST be `(54.98 × 0.90) × 0.21 = 10.39`
- AND `lineTotal` MUST be `(54.98 × 0.90) + 10.39 = 59.87` (49.482 + 10.39, rounded to cents)

#### Scenario: Remove a line item

- GIVEN a draft transaction with 2 line items
- WHEN the cashier removes one line item
- THEN the posTransactionLine MUST be deleted
- AND the totals panel MUST recalculate without the removed line

---

### Requirement: REQ-POS-003: Real-time Total Calculation

The totals panel MUST update in real time as line items are added, edited, or removed.

#### Scenario: Subtotal reflects all lines

- GIVEN a transaction with 3 lines having lineTotals 6.43, 13.90, and 46.94
- WHEN the totals panel is displayed
- THEN `subtotal` MUST equal 67.27
- AND `total` MUST equal `subtotal + totalTax`
@e2e exclude covered by tests/Unit/Service/PosTransactionSubtotalTest.php::testSubtotalSumsEveryLine and ::testTotalIsSubtotalPlusTax (phpunit: computeTotals sums three lines to a subtotal of 67.27, and the total is the subtotal plus the total tax); the totals panel rendering is not driven here

#### Scenario: Tax breakdown groups by rate
@e2e exclude covered by PosTransactionServiceTest::testComputeTotalsGroupsTaxByRate (phpunit): lines at 9% (base 22.00) and 21% (base 45.00) give two breakdown rows 1.98 and 9.45 and totalTax 11.43.

- GIVEN a transaction with lines at 9% BTW (base 22.00) and 21% BTW (base 45.00)
- WHEN the totals panel is displayed
- THEN the tax breakdown MUST show two rows: `9% — base: €22.00 — BTW: €1.98`
  and `21% — base: €45.00 — BTW: €9.45`
- AND `totalTax` MUST equal 11.43

#### Scenario: Zero total on empty cart
@e2e exclude covered by PosTransactionServiceTest::testComputeTotalsEmptyCart (phpunit): a cart without lines computes subtotal, discountTotal, totalTax and total as 0.00.

- GIVEN a draft transaction with no lines
- WHEN the totals panel is displayed
- THEN all fields (subtotal, discountTotal, totalTax, total) MUST display as €0.00

---

### Requirement: REQ-POS-004: Transaction Confirmation

The system MUST support confirming a draft or parked transaction, which locks totals and
emits a CloudEvent.

#### Scenario: Confirm a valid transaction
@e2e exclude covered by PosTransactionServiceCoverageTest::testConfirmStoresTotalsTransitionsAndEmitsTheEvent (phpunit): confirmTransaction stores the recomputed totals and confirmedAt, applies the confirm transition and dispatches pipelinq.PosTransaction.confirmed.

- GIVEN a draft transaction with at least one line item
- WHEN the cashier clicks "Bevestigen" and confirms
- THEN `PosTransactionService::confirmTransaction()` MUST be called
- AND totals MUST be recomputed and persisted on the posTransaction
- AND `status` MUST change to `confirmed`
- AND `confirmedAt` MUST be set to the current ISO 8601 timestamp
- AND a `pipelinq.PosTransaction.confirmed` CloudEvent MUST be emitted

#### Scenario: Confirmation blocked on empty cart
@e2e exclude covered by PosTransactionConfirmGuardTest::testNoLinesIsAnEmptyCart (phpunit): confirming a transaction with no line items is refused with 'Voeg minimaal één artikel toe.'; the disabled button is the form's

- GIVEN a draft transaction with no line items
- WHEN the cashier attempts to click "Bevestigen"
- THEN the button MUST be disabled
- AND an error message "Voeg minimaal één artikel toe" MUST be shown

#### Scenario: Confirmed transaction is read-only

- GIVEN a transaction with `status: confirmed`
- WHEN the cashier views the transaction detail
- THEN line items MUST be displayed as read-only — no add / edit / remove controls
- AND the "Bevestigen" button MUST NOT be shown

---

### Requirement: REQ-POS-005: Transaction Settlement

The system MUST allow settling a confirmed transaction to mark payment received.

#### Scenario: Settle a confirmed transaction
@e2e exclude covered by PosTransactionServiceCoverageTest::testSettleChecksTendersTransitionsAndEmits (phpunit): settleTransaction stores settledAt and applies the settle transition.

- GIVEN a transaction with `status: confirmed`
- WHEN the cashier clicks "Afrekenen" and confirms
- THEN `status` MUST change to `settled`
- AND `settledAt` MUST be set to the current ISO 8601 timestamp
- AND no CloudEvent is emitted on settle (already emitted on confirm)

#### Scenario: Settlement blocked on wrong status
@e2e exclude server-side 422 guard; covered by Newman/PHPUnit

- GIVEN a transaction with `status: draft`
- WHEN the API receives a settle request
- THEN a 422 Unprocessable Entity MUST be returned with message
  "Transactie moet bevestigd zijn voor afrekenen"

---

### Requirement: REQ-POS-006: Refund and Void

The system MUST support refunding a confirmed or settled transaction. Refund requires
manager-level permission.

#### Scenario: Manager refunds a settled transaction
@e2e exclude covered by PosTransactionServiceCoverageTest::testRefundPersistsReasonAndTransitions (phpunit): refundTransaction stores refundReason and refundedAt and applies the refund transition.

- GIVEN a transaction with `status: settled` and the current user has manager role
- WHEN the user clicks "Terugboeken", enters reason "klant ontevreden", and confirms
- THEN `status` MUST change to `refunded`
- AND `refundedAt` MUST be set to the current ISO 8601 timestamp
- AND `refundReason` MUST be stored as "klant ontevreden"

#### Scenario: Non-manager cannot refund

- GIVEN a transaction with `status: settled` and the current user does NOT have manager role
- WHEN the transaction detail is displayed
- THEN the "Terugboeken" button MUST NOT be visible
- AND if called via API directly, a 403 Forbidden MUST be returned

#### Scenario: Refund reason is required
@e2e exclude covered by PosTransactionServiceCoverageTest::testRefundRequiresReason (phpunit): a refund with a blank reason is refused with 'Enter a reason for the refund.' before the transaction is read.

- GIVEN a settled transaction
- WHEN a refund is submitted without a reason (empty or only spaces)
- THEN the refund MUST be refused with "Enter a reason for the refund." (nl: the l10n translation)
- AND the refund MUST NOT proceed: the transaction is not read or changed

---

### Requirement: REQ-POS-007: Park and Resume

The system MUST allow parking a draft transaction to be resumed later.

#### Scenario: Park a draft transaction
@e2e exclude covered by PosTransactionServiceCoverageTest::testParkStampsParkedAt (phpunit) and posTransactionFormActions.spec.js::PosTransactionForm park stores the sale unconfirmed, parks it and returns to the list (vitest): parking stamps parkedAt and runs the park transition (draft to parked); the sale page stores the sale unconfirmed, posts /pos-transactions/{id}/park, says 'Transaction parked.' and returns to the PosTransactions list.

- GIVEN a draft transaction with one or more line items
- WHEN the cashier parks it
- THEN `status` MUST change to `parked` (the `park` transition, from `draft` only)
- AND `parkedAt` MUST be set to the current ISO 8601 timestamp
- AND the cashier MUST be returned to the transactions list with the message "Transaction parked."

#### Scenario: Parked transaction appears in the list

- GIVEN a parked transaction "TXN-2026-0004"
- WHEN the cashier views the transaction list filtered by status "parked"
- THEN "TXN-2026-0004" MUST appear in the list with a "Geparkeerd" status badge
- AND a "Hervatten" action MUST be available on the row

#### Scenario: Resume a parked transaction
@e2e exclude covered by PosTransactionServiceCoverageTest::testResumeClearsParkedAt (phpunit): resuming runs the resume transition (parked to draft) and saves the transaction without parkedAt.

- GIVEN a parked transaction
- WHEN it is resumed (`POST /api/pos-transactions/{id}/resume`)
- THEN `status` MUST change back to `draft`
- AND `parkedAt` MUST be cleared

---

### Requirement: REQ-POS-008: Transaction List View

The system MUST provide a searchable, filterable list of all POS transactions.

#### Scenario: Display transaction list with key columns

- GIVEN multiple transactions exist
- WHEN the cashier navigates to `/pos`
- THEN a table MUST display columns: Reference, Cashier, Terminal, Status, Total, Created
- AND each row MUST be clickable to navigate to the transaction detail
- AND pagination MUST show 20 transactions per page

#### Scenario: Filter by status

- GIVEN transactions with statuses: draft (2), confirmed (3), settled (5), refunded (1)
- WHEN the cashier filters by status "settled"
- THEN exactly 5 transactions MUST be shown

#### Scenario: Search by reference

- GIVEN transactions "TXN-2026-0001" and "TXN-2026-0099"
- WHEN the cashier types "0001" in the search box
- THEN only "TXN-2026-0001" MUST appear

#### Scenario: Empty state

- GIVEN no transactions exist
- WHEN the cashier navigates to `/pos`
- THEN an empty state MUST display "Geen transacties gevonden" with a "Nieuwe transactie" button

---

### Requirement: REQ-POS-009: Transaction Detail View

The system MUST provide a full detail view of a transaction including line items and tax breakdown.

#### Scenario: View transaction core information

- GIVEN a settled transaction with reference "TXN-2026-0001", total 21.53, 9% BTW
- WHEN the cashier navigates to the detail view
- THEN reference, cashier, terminalId, status, confirmedAt, settledAt MUST be displayed
- AND total MUST be formatted as "€ 21,53"

#### Scenario: Line items table on detail view

- GIVEN a transaction with 3 line items
- WHEN the cashier views the detail
- THEN the line items table MUST display: description, quantity, unit price, discount %, tax rate, line total
- AND line totals MUST be formatted as EUR with 2 decimal places

#### Scenario: Tax breakdown on detail view

- GIVEN a transaction with taxBreakdown containing 9% and 21% rows
- WHEN the detail view is rendered
- THEN both tax rows MUST be displayed in the tax breakdown section
- AND the grand total section MUST clearly show: subtotal, − discount, + BTW, = **totaal**

---

### Requirement: REQ-POS-010: CloudEvent Emission on Confirmation

The system MUST emit a `pipelinq.PosTransaction.confirmed` CloudEvent when a transaction
is confirmed, enabling Shillinq to draft a journal entry.

#### Scenario: CloudEvent is emitted on confirm
@e2e exclude server-side WebhookService CloudEvent emission; covered by PHPUnit/Newman

- GIVEN a draft transaction with reference "TXN-2026-0001" and total 21.53
- WHEN `PosTransactionService::confirmTransaction()` is called
- THEN `WebhookService` MUST emit a CloudEvent with:
  - `type: "pipelinq.PosTransaction.confirmed"`
  - `source: "/apps/pipelinq/pos"`
  - `data.transactionId` = transaction UUID
  - `data.reference` = "TXN-2026-0001"
  - `data.total` = 21.53
  - `data.taxBreakdown` = the full tax breakdown array
  - `data.confirmedAt` = ISO 8601 confirmation timestamp
- AND `cloudEventId` MUST be stored on the posTransaction object

#### Scenario: CloudEvent not emitted on settle or refund
@e2e exclude server-side event-suppression assertion; covered by PHPUnit

- GIVEN a confirmed transaction
- WHEN the transaction is settled or refunded
- THEN NO CloudEvent MUST be emitted
- AND only the status and timestamp fields change

### Requirement: A confirmed sale is linked to the open cash shift

A transaction MUST, when it is confirmed, carry a `shift` reference to the cash shift that is open at its till (`terminalId` equals the shift's `drawer`). Without a till, the cashier's open shift MUST be used. When no shift is open, the reference MUST stay empty, and confirming MUST NOT fail.

#### Scenario: a sale at a till with an open shift
@e2e exclude covered by PosTransactionShiftTest::testSaleAtATillFindsTheOpenShiftOnThatTill (phpunit): confirming a sale at till 'Balie 2' looks up the open shift on drawer 'Balie 2' and links it; CashShiftServiceTest::testShiftSummaryNamesItsSalesAndZReport counts the shift's sale.

- GIVEN shift "Dienst 7 okt, Balie 2" is open on drawer "Balie 2"
- WHEN a sale rung up at "Balie 2" is confirmed
- THEN the sale's `shift` is that shift's id
- AND the shift page counts the sale

#### Scenario: no shift is open
@e2e exclude covered by PosTransactionShiftTest::testNoOpenShiftLeavesTheSaleUnlinked (phpunit): with no open shift on the till the lookup gives null and the sale is confirmed without a shift.

- GIVEN no shift is open on drawer "Balie 3"
- WHEN a sale rung up at "Balie 3" is confirmed
- THEN the sale is confirmed with an empty `shift`

### Requirement: The transactions list reads when the sale happened

The transactions list MUST show and filter each transaction by its moment. The moment is its confirmation time, else its parking time; the column falls back to the object's creation time for a draft. The "Vandaag" lens MUST list the transactions whose moment is today.

#### Scenario: a seeded sale

- GIVEN POS-2026-0871 was confirmed 25 days before the set was installed
- WHEN the transactions list opens
- THEN its Aangemaakt column reads that date, not the install date
- AND it is not in the Vandaag lens
