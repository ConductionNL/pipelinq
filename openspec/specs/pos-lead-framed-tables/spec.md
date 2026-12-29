# pos-lead-framed-tables Specification

## Purpose
The lists inside the point of sale and lead cards, the receipt lines, the shift drops and the lead products, draw as framed tables so they read as tables, not loose rows.

## Requirements

### Requirement: The POS and lead card lists are framed tables

The receipt lines, the shift drops and the lead products SHALL draw as framed tables in their cards. The receipt lines
and the drops SHALL read their first column as plain text.

#### Scenario: Board PqReceipt
@e2e exclude covered by framedCardTablesC11.spec.js::frames the receipt lines and reads them as plain text (vitest): the receipt lines widget declares tableFrame and a plain-text row title, which is how the library draws the 1px frame, the white head with its rule and the unlinked description; seen failing with tableFrame turned off. The pixel insets belong to the library's frame style, tested in nextcloud-vue.


@e2e exclude covered by tests/vitest/framedCardTablesC11.spec.js 'frames the receipt lines and reads them as plain text' (vitest): the receipt lines widget declares tableFrame true and rowTitle text. What the library then draws for that declared option is its own and is not measured here. The frame's 1px width and the 18px insets are CSS and not measured.
- **WHEN** a user opens a POS receipt
- **THEN** the Regels table has a 1px frame inside the card, a white head with a rule under it and 18px outer insets
- **AND** each line's description reads as plain text, not a link

#### Scenario: Board PqTillShift
@e2e exclude covered by framedCardTablesC11.spec.js::frames the shift drops (vitest): the Afstortingen widget declares tableFrame, the same frame as the receipt lines; seen failing with tableFrame turned off.


@e2e exclude covered by tests/vitest/framedCardTablesC11.spec.js 'frames the shift drops' (vitest): the shift-drops widget declares tableFrame true. What the library then draws for that declared option is its own and is not measured here.
- **WHEN** a user opens a shift
- **THEN** the Afstortingen table is framed the same way
