# tonal-card-actions-pos-and-lead Specification

## Purpose
The actions inside the cards of the cash shift and lead pages draw as tonal pills, so they read as secondary to the page's primary action.

## Requirements

### Requirement: Card actions on the shift and lead pages are tonal pills

The cash difference's Approve and Reject, the drops card's Add drop and the lead's Add product SHALL draw as tonal
pills, as boards PqTillShift and PqLead draw them.

#### Scenario: Board PqTillShift
@e2e exclude covered by tonalCardActionsC11.spec.js::draws the cash difference Approve and Reject as tonal pills and tonalCardActionsC11.spec.js::draws the drops card Add drop as a tonal pill (vitest): Goedkeuren and Afwijzen are declared with the tonal variant and the Add drop button carries the tonal class; seen failing with Approve turned primary.


@e2e exclude covered by tests/vitest/tonalCardActionsC11.spec.js 'draws the cash difference Approve and Reject as tonal pills' and 'draws the drops card Add drop as a tonal pill' (vitest): the shift-variance actions diff-approve and diff-reject declare the tonal variant and the drops card's add button carries the tonal class. What the library then draws for that declared option is its own and is not measured here.
- **WHEN** a manager opens a counted shift with a pending difference
- **THEN** Goedkeuren and Afwijzen are light-blue pills
- **AND** Afstorting toevoegen in the Afstortingen card is a light-blue pill

#### Scenario: Board PqLead
@e2e exclude covered by tonalCardActionsC11.spec.js::draws the lead products Add product as a tonal pill (vitest): the products card declares addVariant tonal.


@e2e exclude covered by tests/vitest/tonalCardActionsC11.spec.js 'draws the lead products Add product as a tonal pill' (vitest): the lead products widget declares addVariant tonal. What the library then draws for that declared option is its own and is not measured here.
- **WHEN** a user opens a lead
- **THEN** Product toevoegen in the products card is a light-blue pill
