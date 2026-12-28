# lead-overview-one-sheet Specification

## Purpose
The lead page's Overview tab reads as one sheet: the stage strip, the deal, its products, its contacts and its flow runs as sections of one panel, with the product lines as plain text under sortable heads.

## Requirements

### Requirement: The lead overview is one sheet

The lead page's Overview tab MUST draw the stage strip, the deal, its products, its contacts and its flow runs as sections of one panel, the stage strip without a title.

#### Scenario: open a qualified lead
@e2e exclude covered by tests/vitest/leadOverviewOneSheet.spec.js ("draws the overview as one sheet of sections" and "draws the stage strip without a title", vitest over the lead page config): the Overzicht tab is one sheet of sections holding the stage strip, the deal, the product lines, the contacts and the flow runs in that order, and the stage strip has no title; removing a section, reordering them or titling the strip fails it. Rendering on a real lead stays a browser concern.


- GIVEN a lead in the Gekwalificeerd stage
- WHEN the lead page opens on Overzicht
- THEN the stage strip shows without a "Fasen" title
- AND Deal, Producten op deze lead, Contacten en hun rol and the flow runs follow in the same panel

### Requirement: The lead's product lines read as plain text under sortable heads

The products table MUST show each line's product in the main text at normal weight and MUST let the user sort and filter on its heads.

#### Scenario: sort the lines by price
@e2e exclude partly covered by tests/vitest/leadOverviewOneSheet.spec.js 'reads the product lines as plain text under sortable heads' (vitest over the lead page config): the lead's product lines table is declared sortable and filterable with plain text rows, so every head, Prijs included, offers the sort. The order the library's table then puts three lines in is not driven here.
@e2e exclude covered in part by tests/vitest/leadOverviewOneSheet.spec.js ("reads the product lines as plain text under sortable heads", vitest): the lead's product lines widget is declared sortable. That choosing Prijs orders the lines by price is not asserted by any test yet


- GIVEN a lead with three product lines
- WHEN the user sorts on Prijs
- THEN the lines are ordered by price
