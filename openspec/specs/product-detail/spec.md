# product-detail Specification

## Purpose
How the product page lays out its figures and tabs.

## Requirements

### Requirement: The product page's figures and tab strip are as tall as their content

The ProductDetail figures and tab strip SHALL take the height of their content, so no card in the open tab is cut off.

#### Scenario: PqProduct Overview
@e2e exclude covered in part by tests/vitest/productPanelsFitContent.spec.js (vitest): the tab strip and the three figures of the ProductDetail layout are sized to their content and the grid is packed, so a fitted cell ends at its content; dropping sizeToContent on any of them fails it. Not covered: the measured bottom edge of "Gebruikt op deals" and the 20px gap under the figures, which need a rendered page.

- **THEN** "Gebruikt op deals" shows its bottom edge and "Images & spec sheets" stands under it
- **AND** the tabs start 20px under the figures
