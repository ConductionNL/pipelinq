# board-card-and-table-heads Specification

## Purpose
How pipelinq's own cards and tables draw their title and table head the way the boards draw them.

## Requirements

### Requirement: The app's own cards and tables draw the board card title and card table head

A card title the app draws itself SHALL be 17px at 700 on the font's normal line height. A table head the app draws
itself inside a card SHALL be 14px at 600 in the muted text colour on the board's table head ground, with no rule under
the head. A dashboard row list that the board draws with a rule above its first row SHALL set `ruleAbove`.

#### Scenario: PqSearchInsights card titles
@e2e exclude covered by tests/vitest/boardCardAndTableHeads.spec.js 'PqSearchInsights card titles are 17px at 700 on the normal line' (vitest): the card title rule of SearchQueries.vue sets 17px, 700 and line-height normal (17px x 1.2 is the 20.4px line), and all four cards (Search queries, Keywords, Competitors, Connection audit; Dutch labels through l10n) use that class. Read as text from the component's style block and template.

- **GIVEN** the search insight page in the board look
- **THEN** "Zoekopdrachten", "Trefwoorden", "Concurrenten" and "Verbindingscontrole" are 17px/700 on a 20.4px line

#### Scenario: PqZReport bookkeeping table head

@e2e exclude covered by tests/vitest/boardCardAndTableHeads.spec.js 'PqZReport bookkeeping table head is 14px at 600 in the muted ink on the board ground, no rule' (vitest): the Boekhouding table head rule of ZReportBookkeepingWidget sets 14px, 600, the muted text colour and the board's table head ground, and draws no rule under the head. Read as text from the component's style block.

- **GIVEN** a Z-report in the board look
- **THEN** the Boekhouding table heads are 14px/600, muted, on the board's head ground, with no rule under them

#### Scenario: PqSalesOverview "Sluit binnenkort"
@e2e exclude covered by tests/vitest/boardCardAndTableHeads.spec.js 'rule above the first row of the three lists the board rules' (vitest): the sales dashboard's Closing soon record list (with Recent won / lost and Matching prospects) sets ruleAbove, so a rule is drawn above its first row

- **GIVEN** the sales dashboard
- **THEN** the list draws a rule above its first row
