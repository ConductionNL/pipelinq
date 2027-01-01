# pos-receipt-transaction-card Specification

## Purpose
The Transactie and Totalen cards on a POS receipt: which fields they show, in which order, and how the totals list is laid out.

## Requirements

### Requirement: The receipt's transaction card reads as the board

The transaction card on a POS receipt SHALL show Identifier, Status, Cashier, Till, Price display, Client, Created and
Settled in that order, three to a row. Created and Settled SHALL be read-only. The Totals side card SHALL draw each
label beside its value, at the start of the column. The receipt card's print and email buttons SHALL be tonal pills.

#### Scenario: Board PqReceipt
@e2e exclude covered by tests/vitest/posReceiptBoard.spec.js 'labels the transaction fields as the board does, three to a row', 'orders the transaction fields as the board reads them, row by row', 'shows the created and settled moments, which the schema hides elsewhere', 'draws the side column as the board: totals, receipt, related, history' and "draws the receipt card buttons as the board's light-blue pills" (vitest): the Transactie card lists Kenmerk to Afgerekend in order, three to a row, with Aangemaakt and Afgerekend read-only; the Totalen card uses the summary layout; Bon printen and Bon mailen are tonal buttons

- **WHEN** a user opens a settled POS transaction
- **THEN** the Transactie card reads Kenmerk, Status, Kassamedewerker, Kassa, Prijsweergave, Klant, Aangemaakt, Afgerekend
- **AND** the Totalen rows sit close together with their labels at the left
- **AND** Bon printen and Bon mailen are light-blue pills
