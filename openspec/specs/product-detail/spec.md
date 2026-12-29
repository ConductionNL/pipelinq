# product-detail Specification

## Purpose
How the product page lays out its figures and tabs.

## Requirements

### Requirement: The product page's figures and tab strip are as tall as their content

The ProductDetail figures and tab strip SHALL take the height of their content, so no card in the open tab is cut off.

#### Scenario: PqProduct Overview
@e2e exclude covered by productPanelsFitContent.spec.js::sizes product-panels to its content, productPanelsFitContent.spec.js::packs the grid, so a fitted cell ends at its content and productPanelsFitContent.spec.js::puts the tab strip directly under the figures, with the images card after the deals card (vitest): the figures and the tab strip are sized to content on a packed grid, the strip starts on the row where the figures end, and Images & spec sheets follows Used on deals in the Overview; seen failing with the strip moved down to row 5. The 20px between them is the grid margin, the library's, and the pixel render stays with the Playwright walk.
@e2e exclude covered in part by tests/vitest/productPanelsFitContent.spec.js (vitest): the tab strip and the three figures of the ProductDetail layout are sized to their content and the grid is packed, so a fitted cell ends at its content; dropping sizeToContent on any of them fails it. Not covered: the measured bottom edge of "Gebruikt op deals" and the 20px gap under the figures, which need a rendered page.

- **THEN** "Gebruikt op deals" shows its bottom edge and "Images & spec sheets" stands under it
- **AND** the tabs start 20px under the figures
