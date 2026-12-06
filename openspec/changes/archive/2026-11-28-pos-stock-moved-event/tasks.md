# Tasks: pos-stock-moved-event

## 1. Event + dispatch
- [x] Define `PosStockMovedEvent` (`nl.pipelinq.pos.stock.moved`), mirroring `TenderPostedEvent`.
- [x] Resolve each sold line's `product` ref to its `sku` + `unit` via the `product` schema.
- [x] Resolve `administrationId` via `OCA\Shillinq\Service\AdministrationContextService` (soft cross-app dep, fallback `'default'`).
- [x] Dispatch from `PosTransactionService::settleTransaction()`, same commit path as `emitTendersPosted()`; fire-and-forget (never aborts settle).

## 2. Tests
- [x] Unit test: event `toCloudEvent()` shape.
- [x] Unit test: settle emits one `PosStockMovedEvent` with all sold lines mapped to sku/qty/unit.
- [x] Unit test: settle still succeeds when the event dispatch throws (fire-and-forget).
- [x] Unit test: a line whose product has no resolvable sku still appears in the payload (empty productRef) — shillinq audits it, pipelinq does not drop it.

## 3. Verification
- [x] `composer.phar install` + `vendor/bin/phpunit -c phpunit-unit.xml --no-coverage` green.
- [x] Live end-to-end with shillinq's `PosStockDecrementListener` (tracked on the shillinq side, `inventory-pos-decrement`).
  - Live 28 Nov 2026 (sandbox NC 34.0.6 + MariaDB, OpenRegister main, pipelinq and shillinq development): pipelinq product `MUG-ZD-1` (unit piece), a shillinq `InventoryStock` row for that SKU in administration `default` (location MAIN, 20 on hand), a POS sale of 2, two cash tenders summing to the total incl. VAT (EUR 30.25), confirm, settle. Settle answered `settled`; shillinq's listener issued one posted StockMove of 2 with `referenceDocumentUri` `shillinq://delivery/pos-<posTxnId>#line-0`, and the stock row went from 20 to 18 on hand. (Sandbox notes: shillinq logs a FIFO partial allocation because the row has no valuation lots, and `quantityAvailable` stays 20; both are shillinq's valuation and availability, not this event.)
