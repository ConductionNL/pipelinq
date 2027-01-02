---
status: done
---

# POS Barcode Scan (HID + camera)

**Status**: active
**Capability**: pos-barcode-scan
**Schema.org mapping**: `schema:gtin` (barcode)

**OpenSpec changes**:
- `pos-barcode-scan` (archived 2026-05-31) — Initial: HID keyboard-wedge detection (rapid-burst + Enter, never hijacks normal typing) + camera `BarcodeDetector` scanning (feature-detected, graceful HID-only fallback) via the `useBarcodeScanner` composable; `useBarcodeProductLookup` resolving scanned barcodes through the IDOR-safe server endpoint; `ProductCatalogService::lookupByBarcode` extended to return a zero-based `variantIndex` and exclude inactive variants (top-level priority preserved); unified `BarcodeScanner.vue` wired into `ProductBarcodeSearch.vue`; nl+en i18n; 5 Dutch seed products with EAN-13 + variant barcodes.

---

**Feature tier:** P0-must
**Demand evidence:** 13/13 competitors
**Depends on:** pos-product-catalogue (`product.barcode`, `product.variants[].barcode`)

## Purpose

Define barcode input and product lookup on the pipelinq till. A keyboard-wedge scanner types into the sale page's barcode field; the server resolves the code (product or active variant) through an IDOR-safe endpoint; the page puts the product on the sale or reports that nothing was found.

## Implementation notes (as built)

- The scan input is the barcode field of **`src/views/pos/PosTransactionForm.vue`** (`addFromBarcode`). The `useBarcodeScanner` / `useBarcodeProductLookup` composables, `BarcodeScanner.vue` (HID burst detection and `BarcodeDetector` camera mode) and `ProductBarcodeSearch.vue` described by the archived change were removed as unreachable code; `tests/vitest/posBookingsDeadCode.spec.js` asserts they stay gone. The requirements below describe the till as it ships (synced 23 Dec 2026).
- Barcode resolution is the server-authoritative, IDOR-safe endpoint `POST /apps/pipelinq/api/products/barcode-lookup` (`ProductCatalogService`). It answers the matched product plus a zero-based `variantIndex` (null on a top-level match).
- Scanned input is treated as untrusted: trimmed and validated for length (≤ 64) and charset (`[A-Za-z0-9 .-]`) on the server before any lookup.

---

## Requirements

### Requirement: REQ-PBS-001: A keyboard-wedge scan is read by the till's barcode field

The sale page (`src/views/pos/PosTransactionForm.vue`) MUST hold a labelled "Scan or type a barcode" field inside its own form, focused when the page opens, so a USB/Bluetooth keyboard-wedge scanner types the code into it and its trailing Enter submits the form. Submitting looks the code up (`addFromBarcode`); an empty field adds an empty line instead. There is no separate scan detector: the `useBarcodeScanner` composable (rapid-burst timing, minimum length, buffer reset) and `BarcodeScanner.vue` were removed as unreachable code (asserted by `tests/vitest/posBookingsDeadCode.spec.js`), so ordinary typing in other fields is never intercepted.

#### Scenario: HID scan is detected
@e2e exclude covered by posSaleBoardLook.spec.js::the new sale (PqPointOfSale) adds the product a barcode finds, and one more of it on a second scan (vitest): the scanned code 8712345000124 submitted from the barcode field is posted to /apps/pipelinq/api/products/barcode-lookup as { barcode: '8712345000124' } and the product it finds lands on the sale.

- GIVEN the sale page is open with its barcode field focused
- WHEN a scanner types "8712345000124" into the field and sends Enter
- THEN the till MUST post `{ barcode: "8712345000124" }` to `POST /apps/pipelinq/api/products/barcode-lookup`
- AND the product it finds MUST be put on the sale

#### Scenario: An empty submit adds an empty line
@e2e exclude covered by posTransactionFormCart.spec.js::PosTransactionForm barcode adds an empty line, open for editing, when no barcode was typed (vitest): a blank field posts nothing and adds one empty line, open for editing.

- GIVEN the barcode field holds only spaces
- WHEN its form is submitted
- THEN no lookup request MUST be sent
- AND one empty line (quantity 1, VAT 21) MUST be added, open for editing

---

### Requirement: REQ-PBS-002: Camera scanning is not offered

The till MUST NOT offer a camera scan mode: the `BarcodeDetector` camera overlay was removed together with `BarcodeScanner.vue`, so no browser camera permission is ever requested. Bringing camera scanning back needs its own change.

#### Scenario: The sale page asks for no camera
@e2e exclude covered by posBookingsDeadCode.spec.js::unreachable POS, product and booking code src/components/products/BarcodeScanner.vue is deleted (vitest): the scanner component and src/composables/useBarcodeScanner.js, the only code that opened a camera stream, no longer exist.

- GIVEN the sale page
- THEN no camera button or camera overlay MUST be rendered
- AND the barcode field MUST be the only way to scan


---

### Requirement: REQ-PBS-004: Product lookup by barcode

`POST /apps/pipelinq/api/products/barcode-lookup` (`ProductCatalogController::lookupBarcode` over `ProductCatalogService::lookupByBarcode`) MUST resolve a scanned barcode to a `product` of this app's register and product schema. The (untrusted) value is trimmed and validated for length (at most 64) and charset (`[A-Za-z0-9 .-]`) before anything is read. A hit answers 200 `{ product, variantIndex }` (`variantIndex` null on a top-level match); nothing found answers 404; a barcode that more than one product carries answers 409 `{ status: "ambiguous", barcode, products }`; an invalid value answers 422.

#### Scenario: Barcode matches a product directly
@e2e exclude covered by ProductCatalogServiceTest::testMatchProductByBarcodeTopLevel (phpunit): with Shampoo Keratine carrying barcode 8710919041022 the match is that product with variantIndex null; ProductCatalogControllerTest::testLookupBarcodeReturnsProductWithNullVariantIndexOnTopLevelMatch asserts the 200 answer { product, variantIndex: null }.

- GIVEN a `product` object exists with `barcode: "8710919041022"` (Shampoo Keratine)
- WHEN the till posts `{ barcode: "8710919041022" }` to the barcode lookup
- THEN the answer MUST be 200 `{ product: <Shampoo Keratine>, variantIndex: null }`

#### Scenario: Lookup is exact-match for barcode strings
@e2e exclude covered by ProductCatalogServiceBarcodeLookupTest::testOnlyTheWholeBarcodeMatches (phpunit): 8710919041022 with surrounding spaces finds the product; 871091904102 (a prefix) and 87109190410229 (one digit more) find nothing.

- GIVEN a `product` exists with `barcode: "8710919041022"`
- WHEN the lookup is asked for `" 8710919041022 "`, `"871091904102"` or `"87109190410229"`
- THEN only the first (trimmed to the whole barcode) MUST match that product
- AND a prefix or a longer code MUST match nothing

#### Scenario: No match returns not_found
@e2e exclude covered by ProductCatalogControllerTest::testLookupBarcodeMaps404WhenNothingMatches (phpunit): barcode 0000000000000 answers 404 with no product and an error naming 0000000000000.

- GIVEN no `product` exists with `barcode: "0000000000000"`
- WHEN the lookup is asked for `"0000000000000"`
- THEN the answer MUST be 404 with the error "No product found for barcode 0000000000000" and no `product`

#### Scenario: Malformed scan returns invalid
@e2e exclude covered by ProductCatalogServiceBarcodeLookupTest::testMalformedBarcodeIsRefused (phpunit): abc;DROP is refused with 'The barcode is not valid.' and the product list is never read; ProductCatalogControllerTest::testLookupBarcodeMaps422ForMalformedBarcode asserts the refusal answers 422.

- GIVEN a scanned string fails the length/charset guard (control characters, > 64 chars, or a character outside `[A-Za-z0-9 .-]`)
- WHEN the lookup is asked for that string
- THEN the answer MUST be 422 "The barcode is not valid." WITHOUT any product being read
- AND the till MUST show the "No product found for barcode {barcode}" feedback

#### Scenario: Ambiguous match returns ambiguous
@e2e exclude covered by ProductCatalogServiceTest::testMatchProductByBarcodeRefusesABarcodeTwoProductsCarry and ProductCatalogControllerTest::testLookupBarcodeMaps409AndNamesBothProductsWhenTheBarcodeIsAmbiguous (phpunit): two products sharing barcode 8712345000124 give no first match; the lookup answers 409 with both products named.

- GIVEN two `product` objects carry the same barcode value (a data integrity error in the catalogue)
- WHEN the till posts that barcode to the barcode lookup
- THEN the answer MUST be 409 `{ status: "ambiguous", barcode, products: [{ id, name }, ...] }` naming every product that carries it
- AND no product MUST be returned as the match

---

### Requirement: REQ-PBS-005: Variant barcode resolution

When a direct product-level barcode match fails, the lookup MUST search `product.variants[].barcode` and return the parent product, the matched variant object, and its zero-based `variantIndex`. This resolution is performed server-side by `ProductCatalogService::matchProductByBarcode`.

#### Scenario: Variant barcode resolves to parent product and variant
@e2e exclude covered by ProductCatalogServiceTest::testMatchProductByBarcodeVariantResolvesParentAndIndex (phpunit): barcode 8714100247045 resolves to Haargel Flex Hold with variantIndex 1 and matchedVariantSku HAR-GEL-002-150; ProductCatalogControllerTest::testLookupBarcodeSurfacesMatchedVariantIndex asserts the 200 answer carries that variantIndex and matchedVariantSku.

- GIVEN a `product` "Haargel Flex Hold" with variants 75 ml (`8714100247038`), 150 ml (`{ sku: "HAR-GEL-002-150", barcode: "8714100247045" }`) and 300 ml
- WHEN the lookup is asked for `"8714100247045"`
- THEN the answer MUST be `{ product: <Haargel Flex Hold, matchedVariantSku: "HAR-GEL-002-150", matchedVariantIndex: 1>, variantIndex: 1 }`

#### Scenario: Inactive variant is excluded from lookup
@e2e exclude covered by ProductCatalogServiceTest::testMatchProductByBarcodeExcludesInactiveVariant (phpunit): a barcode that only an inactive variant carries matches nothing.

- GIVEN a variant exists with `barcode: "8714100247045"` and `status: "inactive"`
- WHEN `lookupByBarcode("8714100247045")` is called
- THEN the lookup MUST return `{ status: 'not_found' }`
  (Inactive variants MUST NOT appear in scan results to avoid selling discontinued items)

#### Scenario: Top-level barcode is checked before variant scan
@e2e exclude covered by ProductCatalogServiceTest::testMatchProductByBarcodeTopLevelTakesPriorityOverVariant (phpunit): with product A's top-level barcode equal to a variant barcode of product B, product A is returned with no variant index.

- GIVEN a `product` A has `barcode: "8714100247021"` (top-level)
- AND a different `product` B has a variant with `barcode: "8714100247021"`
- WHEN `lookupByBarcode("8714100247021")` is called
- THEN product A MUST be returned (top-level match takes priority)
- AND variant scan of product B MUST NOT be performed (short-circuit on first match)

---

### Requirement: REQ-PBS-006: User-facing scan feedback on the sale page

The sale page MUST tell the cashier what a scan did: a found product goes on the sale with a "The barcode found {name} in Products." hint, anything else shows the "No product found for barcode {barcode}" error and leaves the code in the field.

#### Scenario: Found product goes on the sale
@e2e exclude covered by posSaleBoardLook.spec.js::the new sale (PqPointOfSale) adds the product a barcode finds, and one more of it on a second scan (vitest): City map is added as one line (product p-map, VAT 9), a second scan of 8712345000124 raises its quantity to 2, and the lines hint reads 'The barcode found City map in Products.'

- GIVEN the sale page
- WHEN a scanned barcode finds a product P
- THEN P MUST be added to the sale as a line, or its existing line's quantity raised by one
- AND the hint "The barcode found {name} in Products." MUST be shown and the barcode field cleared

#### Scenario: Not-found shows Dutch error
@e2e exclude covered by posTransactionFormCart.spec.js::PosTransactionForm barcode reports an unknown barcode, keeps it in the field and adds nothing (vitest): a refused lookup for ' 8712 ' shows the error 'No product found for barcode 8712', clears the found-hint, keeps ' 8712 ' in the field and adds no line.

- GIVEN a scan the lookup does not resolve (404 or 422)
- THEN the page MUST show the error `t('pipelinq', 'No product found for barcode {barcode}', { barcode })`
- AND the scanned code MUST stay in the barcode field and no line MUST be added

#### Scenario: Ambiguous match shows Dutch error
@e2e exclude covered by posTransactionFormCart.spec.js::PosTransactionForm barcode reports a barcode that more than one product carries and adds no line (vitest): a 409 `ambiguous` answer shows 'Multiple products found for barcode 8712345000124', adds no line and keeps the code in the field.

- GIVEN the lookup answers `ambiguous` for a scanned barcode
- WHEN the cashier scans that barcode on the sale page
- THEN the sale page MUST display `t('pipelinq', 'Multiple products found for barcode {barcode}', { barcode })`
- AND no line MUST be added and the scanned code MUST stay in the barcode field

#### Scenario: Loading state shown during lookup
@e2e exclude spec drift, no test can hold: `BarcodeScanner.vue` and `useBarcodeProductLookup` were removed (asserted by posBookingsDeadCode.spec.js), and the barcode field is not disabled while a lookup runs. The scenario needs rewriting against the sale page's barcode field

- GIVEN a scan event is received
- WHEN `useBarcodeProductLookup` is awaiting a server response
- THEN `BarcodeScanner.vue` MUST display a spinner or loading indicator
- AND the HID text input MUST be disabled during the lookup to prevent double-scans

#### Scenario: i18n keys present in both locale files
@e2e exclude code-shape rule: asserted by reading source, l10n or manifest files, not by driving a page

- GIVEN `l10n/en.json` and `l10n/nl.json`
- THEN both files MUST contain all 8 translation keys defined in `design.md`
- AND no hardcoded Dutch or English strings MUST appear in Vue component templates
