# Delta: dashboard-widgets-on-demand

## ADDED Requirements

### Requirement: A Dashboard without pipelinq widgets loads no pipelinq translations

The scripts every Dashboard loads for pipelinq's widgets SHALL be added without
pipelinq's translation catalogue. The catalogue in the page's language SHALL
load once, before the first pipelinq widget the Dashboard draws is mounted.

#### Scenario: No pipelinq widget on the layout

- **GIVEN** a Dutch user whose Dashboard layout holds no pipelinq widget
- **WHEN** the Dashboard loads
- **THEN** `apps/pipelinq/l10n/nl.js` is not requested

#### Scenario: A pipelinq widget on the layout

- **GIVEN** a Dutch user whose Dashboard layout holds the my leads widget
- **WHEN** the Dashboard draws it
- **THEN** `apps/pipelinq/l10n/nl.js` is requested once, before the widget mounts, and the widget shows its Dutch texts

#### Scenario: The catalogue does not load

- **GIVEN** the catalogue answers with an error
- **WHEN** the Dashboard draws a pipelinq widget
- **THEN** the widget mounts with its English texts
