# caller-chooser-board-table Specification

## Purpose
The caller chooser in the screen pop: the table of matching contacts an agent picks the caller from, drawn as the board inside its dialog.

## Requirements

### Requirement: The caller chooser table is drawn as the board
The caller chooser MUST draw its matches within the dialog's content width, with long addresses wrapping, the name
column flush with the start of the content and the Select column flush with its end. The column heads MUST be 13px
semibold in soft ink on the dialog ground, and each name MUST be semibold.

#### Scenario: Three contacts match the caller
@e2e exclude covered in part by tests/vitest/callerChooserBoardTable.spec.js (vitest, which reads the stylesheet of ScreenPopModal.vue): the table has a fixed layout that wraps long addresses, starts flush with the content edge and ends the button flush with it, so it cannot be wider than the dialog's content by its rules. No test renders three matches and measures the table or the Select buttons against the dialog
- **GIVEN** three contacts match 078 612 33 41, one with a long address
- **WHEN** the chooser opens
- **THEN** the table MUST be as wide as the dialog's content and every Select button MUST be inside the dialog
