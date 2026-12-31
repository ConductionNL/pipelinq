# side-figures-and-diff-head Specification

## Purpose
Key figures in the side cards of the cash shift and lead pages, and the header of the cash difference card while it waits for a manager.

## Requirements

### Requirement: A side card's figure is drawn at the board size

The opening float on a cash shift and the win chance on a lead MUST be drawn as 26px figures in their side cards.

#### Scenario: open a counted shift
@e2e exclude covered by sideFiguresAndDiffHead.spec.js::sets the opening float as the board figure (vitest): the Beginsaldo card's title field is declared at size 26, the figure the board draws; seen failing with the size turned to 25. The euro formatting of the amount is the library's currency format.

@e2e exclude covered by tests/vitest/sideFiguresAndDiffHead.spec.js 'sets the opening float as the board figure' (vitest): the shift-opening widget on CashShiftDetail declares its title field at size 26. What the library then draws for that declared option is its own and is not measured here. The amount shown is the shift's own float and is not asserted.


- GIVEN a cash shift with an opening float of 100 euro
- WHEN the shift page opens
- THEN the Beginsaldo card shows "€ 100,00" at 26px

### Requirement: The cash difference card names the reconciliation and draws no pending pill

The cash difference card MUST carry the line "Afstemming" under its title. While the difference waits for a manager the card MUST draw no header pill; an approved or rejected difference MUST keep its pill.

#### Scenario: a difference outside the margin waits
@e2e exclude covered by sideFiguresAndDiffHead.spec.js::names the cash difference card with the board subtitle and sideFiguresAndDiffHead.spec.js::draws no header pill while the difference waits, and keeps the outcome pills (vitest): the Kasverschil card carries the subtitle Afstemming and maps the pending state to no pill; seen failing with the pending pill restored.

@e2e exclude covered by tests/vitest/sideFiguresAndDiffHead.spec.js 'names the cash difference card with the board subtitle' and 'draws no header pill while the difference waits, and keeps the outcome pills' (vitest): the shift-variance widget declares the subtitle that reads Afstemming in Dutch and an empty header pill for pending. What the library then draws for that declared option is its own and is not measured here.


- GIVEN a counted shift whose difference is pending
- WHEN the shift page opens
- THEN the Kasverschil card reads "Afstemming" under its title
- AND no "In behandeling" pill shows in its header

#### Scenario: an approved difference
@e2e exclude covered by sideFiguresAndDiffHead.spec.js::draws no header pill while the difference waits, and keeps the outcome pills (vitest): the approved state maps to the Goedgekeurd pill and the rejected state to Afgewezen.

@e2e exclude covered by tests/vitest/sideFiguresAndDiffHead.spec.js 'draws no header pill while the difference waits, and keeps the outcome pills' (vitest): the shift-variance widget's header pill maps approved to the label that reads Goedgekeurd in Dutch and rejected to Afgewezen. What the library then draws for that declared option is its own and is not measured here.


- GIVEN a counted shift whose difference is approved
- WHEN the shift page opens
- THEN the Kasverschil card shows the "Goedgekeurd" pill
