---
status: done
---

# POS Product Catalogue

**Status**: active
**Capability**: pos-product-catalogue
**Schema.org mapping**: `schema:Product` (product), `schema:gtin` (barcode)

**OpenSpec changes**:
- `pos-product-catalogue` (archived 2026-05-31) — Initial: extend the `product` schema into a POS-grade product master (variants matrix, modifier groups, quantity price tiers, explicit Dutch BTW class, barcode/EAN, service duration); server-authoritative ProductCatalogService (BTW class→rate, effective price for qty+variant, scoped barcode lookup) + ProductCatalogController endpoints; Vue variant/modifier/price-tier editors, BTW-class selector, barcode scan view; 5 Dutch seed products.

---

**Feature tier:** P0-must
**Schema.org mapping:** `schema:Product` (product), `schema:gtin` (barcode)
**Demand evidence:** 13/13 competitors

These additions make the product catalog usable as a POS-grade product master for Shillinq and retail/salon POS integrations, while preserving backward compatibility with the existing flat CRM product fields (CRM deal-lines continue to work unchanged).

---

## Purpose

Extend the existing `product` schema into a POS-grade product master (variants matrix, modifier groups, quantity price tiers, explicit Dutch BTW class, barcode/EAN, service duration) backed by a server-authoritative ProductCatalogService and Controller. These additions make the catalog usable as a POS product master for Shillinq and retail/salon POS integrations while preserving backward compatibility with the existing flat CRM product fields.

## Requirements

### Requirement: REQ-PPC-001: Product Variants

The system MUST allow defining a variant matrix on a product so that a single product master can represent multiple SKUs (e.g. size × colour).

#### Scenario: Define a variant matrix

- GIVEN a product "T-shirt Conduction" is open for editing
- WHEN the user opens the Varianten panel and adds attributes "maat" (S, M, L) and "kleur" (Wit, Zwart)
- THEN the system MUST store each combination as a variant object with a unique `sku`, `attributes` map, `unitPrice`, `barcode`, and `status`
- AND each variant MUST inherit the parent product's `unitPrice` as a default that can be overridden per variant

#### Scenario: Override variant price
@e2e exclude covered by ProductCatalogServiceTest::testResolveEffectivePriceUsesVariantOverride (phpunit): the overridden variant resolves at 21.95 from source 'variant' while the sibling variant still resolves at its own 19.95.

- GIVEN a product with three variants (S Wit, M Wit, L Wit) all at €19.95
- WHEN the user sets the "L Zwart" variant price to €21.95
- THEN only that variant's `unitPrice` changes
- AND all other variants retain their existing prices

#### Scenario: Deactivate a variant
@e2e exclude covered in part by ProductCatalogServiceTest::testResolveEffectivePriceRejectsInactiveVariant and testMatchProductByBarcodeExcludesInactiveVariant (phpunit): an inactive variant is refused when its price is resolved and is skipped by the barcode lookup, while its product and the other variants still resolve; turning the check off fails both. Not covered: the product search list itself and the parent product's stored `status`.

- GIVEN a product with six variants
- WHEN the user sets one variant's `status` to `inactive`
- THEN that variant MUST NOT appear in POS product search results
- AND the parent product MUST remain `active`

#### Scenario: Variant SKU uniqueness
@e2e exclude covered in part by ProductCatalogServiceTest::testVariantSkusUnique (phpunit): two variants with the same SKU, or an empty one, make variantSkusUnique answer false, so the save can be blocked; dropping the duplicate check fails it. Not covered: the form's message "SKU TSH-S-WIT is already used by another variant".

- GIVEN an existing variant with `sku` "TSH-S-WIT"
- WHEN the user tries to save a new variant with the same `sku` on the same product
- THEN the form MUST show a validation error: "SKU TSH-S-WIT is already used by another variant"
- AND the save MUST be blocked

---

### Requirement: REQ-PPC-002: Modifier Groups

The system MUST allow attaching named modifier groups to a product so that POS staff can prompt the customer for configurable add-ons or substitutions at checkout.

#### Scenario: Add a modifier group

- GIVEN a product "Cappuccino"
- WHEN the user adds a modifier group "Melksoort" with `required=false`, `multiSelect=false`, and options "Volle melk (€0.00)", "Havermelk (+€0.60)"
- THEN the group MUST be stored on the product's `modifierGroups` array
- AND the product detail MUST show the group card with all options and their price adjustments

#### Scenario: Required modifier group enforced at POS

- GIVEN a product "Cappuccino" with modifier group "Grootte" (`required=true`, `min=1`, `max=1`)
- WHEN a POS operator adds the product to a cart without choosing a Grootte option
- THEN the checkout MUST block line completion until a Grootte option is selected

#### Scenario: Multi-select modifier

- GIVEN a product "Knippen en Föhnen" with modifier group "Extra behandeling" (`required=false`, `multiSelect=true`, `max=3`)
- WHEN a salon employee selects "Kleur bijwerken" and "Voedingsmasker"
- THEN both options MUST be recorded and their `priceAdjustment` values MUST be summed and added to the line total

#### Scenario: Modifier group deleted

- GIVEN a product with modifier group "Melksoort"
- WHEN the user removes the group
- THEN `modifierGroups` MUST no longer contain that group
- AND no orphaned option data MUST remain

---

### Requirement: REQ-PPC-003: Quantity-Based Price Tiers

The system MUST allow defining price tiers so that the unit price automatically decreases when the ordered quantity reaches a threshold.

#### Scenario: Price tier selection at checkout
@e2e exclude covered in part by ProductCatalogServiceTest::testResolveEffectivePriceAppliesTier (phpunit): A4 Papier 500 vel at quantity 6 resolves at 4.75 from source 'tier' with the tier label, and resolveTier picks the highest tier at or below the quantity; reversing the quantity comparison fails six tests. Not covered: the line total of 6 x 4.75 = 28.50, which the cart computes in the browser.

- GIVEN a product "A4 Papier 500 vel" with tiers: qty≥1 → €5.49, qty≥5 → €4.75, qty≥10 → €4.25
- WHEN the POS operator sets quantity to 6
- THEN the applied `unitPrice` MUST be €4.75 (tier: qty≥5)
- AND the line total MUST be 6 × €4.75 = €28.50

#### Scenario: Tier falls back to base price
@e2e exclude covered by ProductCatalogServiceTest::testResolveEffectivePriceFallsBackToBase (phpunit): with tiers from 1 and 5, quantity 2 resolves unitPrice 5.49 from the qty>=1 tier; testResolveTierSelectsCorrectTier picks the qty>=1 tier for quantity 2 among three tiers.

- GIVEN the same product with three tiers
- WHEN the quantity is 2
- THEN the applied `unitPrice` MUST be €5.49 (tier: qty≥1)

#### Scenario: Tiers stored in ascending order
@e2e exclude covered in part by ProductCatalogServiceTest::testSortPriceTiersSortsAndCleans (phpunit): tiers saved as 10, 1, 5 come back as 1, 5, 10 and a tier below 1 is dropped; reversing the comparison fails it and four more tests. Not covered: the detail view's display order.

- GIVEN a user saves tiers in the order qty≥10, qty≥1, qty≥5
- WHEN the object is saved
- THEN `priceTiers` MUST be sorted ascending by `minQuantity` in the stored object
- AND the detail view MUST display them in ascending order

#### Scenario: Delete a tier
@e2e exclude covered in part by ProductCatalogServiceTest::testRemovingTheMiddleTierLeavesTwoTiersThatStillPrice (phpunit): with the middle tier gone, two tiers remain in order and a quantity of 6 now prices at the lower tier. Not covered: the remove button and the save without error.

- GIVEN a product with three tiers
- WHEN the user removes the middle tier (qty≥5)
- THEN only two tiers MUST remain
- AND the product MUST save without error

---

### Requirement: REQ-PPC-004: Dutch BTW Class

The system MUST allow assigning an explicit Dutch BTW class to each product and MUST auto-populate `taxRate` from the class to prevent inconsistencies.

#### Scenario: BTW class drives taxRate

- GIVEN a product form is open
- WHEN the user selects `btwClass = laag`
- THEN `taxRate` MUST automatically be set to 9
- AND the taxRate field MUST be read-only when a btwClass is selected

#### Scenario: BTW class enum values
@e2e exclude covered by ProductCatalogServiceTest::testBtwClassToRateMapsAllClasses, testBtwClassToRateFailsClosedToHigh and testIsValidBtwClass (phpunit): exactly four classes map to 21, 9, 0 and 0, and an empty or unknown class fails closed to 21; the classes are named high, low, zero and exempt in the app, not hoog, laag, nul and vrijgesteld

- The `btwClass` field MUST accept exactly four values:
  - `hoog` → taxRate 21 (standaard BTW-tarief)
  - `laag` → taxRate 9 (verlaagd BTW-tarief: voedsel, geneesmiddelen, boeken)
  - `nul` → taxRate 0 (nultarief: export, intracommunautair)
  - `vrijgesteld` → taxRate 0 (vrijgesteld van BTW: medische diensten, onderwijs)
- AND the server MUST treat the BTW class as the source of truth for the rate (`ProductCatalogService::btwClassToRate`), failing closed to the 21% high rate for an unknown or empty class.

#### Scenario: btwClass facet filter on product list

- GIVEN a product list containing products with btwClass hoog (4), laag (2), vrijgesteld (1)
- WHEN the user clicks the "BTW Klasse" facet sidebar and selects "laag"
- THEN only 2 products MUST be displayed

#### Scenario: Existing products without btwClass

- GIVEN an existing product created before this change that has `taxRate=21` but no `btwClass`
- WHEN the product detail is viewed
- THEN `btwClass` MUST display as empty (not auto-inferred)
- AND the product MUST remain valid without requiring a `btwClass`

---

### Requirement: REQ-PPC-005: Barcode Field and Scanner Lookup

The system MUST store a barcode per product (and per variant) and MUST allow barcode scan input in the product search to jump directly to the matching product.

#### Scenario: Save product with barcode

- GIVEN the product form
- WHEN the user types "8714100838623" in the Barcode field and saves
- THEN `barcode` MUST be stored on the product object
- AND the product detail MUST display the barcode value

#### Scenario: Scanner lookup — product found
@e2e exclude HTTP contract: the scenario is an API call and response with no page in between; asserted in Newman, not in a browser

- GIVEN a product "Cappuccino" with barcode "8714100838623"
- WHEN a barcode scanner sends "8714100838623" via USB HID to the product search input
- THEN the lookup MUST resolve server-side (`POST /api/products/barcode-lookup`), scoped to this app's own register + product schema
- AND if there is exactly one match, the view MUST navigate directly to the product detail

#### Scenario: Scanner lookup — no match
@e2e exclude covered in part by ProductCatalogControllerTest::testLookupBarcodeMaps404WhenNothingMatches (phpunit): a barcode nothing matches answers 404, with no product and an error that names the scanned code; answering 200 for a miss fails it. Not covered: the empty state wording in the view and clearing the scan.

- GIVEN no product with barcode "9999999999999" exists
- WHEN the scanner sends "9999999999999"
- THEN the lookup MUST return 404 and the view MUST show an empty state: "Geen product gevonden voor barcode 9999999999999"
- AND the user MUST be able to clear the scan and search by name instead

#### Scenario: Variant barcode lookup
@e2e exclude covered in part by ProductCatalogServiceTest::testMatchProductByBarcodeVariantResolvesParentAndIndex and ProductCatalogControllerTest::testLookupBarcodeSurfacesMatchedVariantIndex (phpunit): a variant's barcode returns its parent product with the variant's SKU and its index in the variants list; returning another index fails the service test. Not covered: opening the product detail and highlighting the variant row.

- GIVEN a product "T-shirt Conduction" where variant "M Zwart" has barcode "8712345600008"
- WHEN the scanner sends "8712345600008"
- THEN the product detail for "T-shirt Conduction" MUST open
- AND the Varianten panel MUST highlight the "M Zwart" variant row

---

### Requirement: REQ-PPC-006: Service Duration

The system MUST allow specifying a duration in minutes for service-type products to support appointment scheduling and salon booking integrations.

#### Scenario: Duration field visible for service type

- GIVEN a product form with `type = service`
- THEN the "Duur (minuten)" field MUST be visible and editable

#### Scenario: Duration field hidden for physical products

- GIVEN a product form with `type = product`
- THEN the "Duur (minuten)" field MUST NOT be visible

#### Scenario: Duration stored and displayed

- GIVEN a service product "Knippen en Föhnen" with `duration = 60`
- WHEN the user views the product detail
- THEN the duration MUST be displayed as "60 minuten" (or "1 uur") in the product info panel
