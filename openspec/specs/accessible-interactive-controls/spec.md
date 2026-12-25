# accessible-interactive-controls Specification

## Purpose
A control that acts on a click is a real button or carries role, tab stop and Enter and Space handlers, so it works from the keyboard. From change keyboard-accessible-click-toggles.

## Requirements

### Requirement: Div-based interactive controls MUST expose a keyboard path

Any non-native interactive element with a primary `@click` handler MUST be reachable and operable by keyboard.

Specifically, a `<div>` or `<span>` carrying a `@click` handler as its
primary interaction (not merely a stop-propagation guard) MUST carry
`role="button"` (or an equivalent ARIA role matching its behavior),
`tabindex="0"`, and a keydown handler that activates on both Enter and Space, matching the click
behavior exactly. Toggle controls additionally MUST expose `aria-expanded`.

#### Scenario: Dashboard widget header toggle is keyboard-operable

@e2e exclude covered by prospectWidgetToggleKeyboard.spec.js::ProspectWidget expand toggle is a native button whose aria-expanded follows each activation (vitest): the toggle is a native button, so Enter and Space act as a click, and aria-expanded and the body follow each activation.

- **GIVEN** the Prospect Discovery dashboard widget's collapsible header
  (`ProspectWidget.vue`)
- **WHEN** a keyboard-only user Tabs to the header and presses Enter or Space
- **THEN** the widget expands/collapses identically to a mouse click
- **AND** `aria-expanded` reflects the current state

#### Scenario: Dashboard widget navigation card is keyboard-operable

- **GIVEN** the Complaints Overview dashboard widget (`ComplaintsOverviewWidget.vue`), whose
  entire body navigates to the Complaints list
- **WHEN** a keyboard-only user Tabs to the widget and presses Enter or Space
- **THEN** the app navigates to the Complaints list identically to a mouse click

#### Scenario: Project WBS phase row toggle is keyboard-operable

- **GIVEN** a phase row in the Project detail WBS tree (`ProjectWbsTree.vue`)
- **WHEN** a keyboard-only user Tabs to the row and presses Enter or Space
- **THEN** the phase expands/collapses identically to a mouse click
- **AND** `aria-expanded` reflects the current state

#### Scenario: Find Client widget result row is keyboard-operable

- **GIVEN** a client search result row in the Find Client dashboard widget
  (`FindClientWidget.vue`)
- **WHEN** a keyboard-only user Tabs to the row and presses Enter or Space
- **THEN** the app opens that client's detail view identically to a mouse click
