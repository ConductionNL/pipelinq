## ADDED Requirements

### Requirement: The lead pipeline screen reads the engine template

The lead analytics screen SHALL take its figures from OpenRegister's report engine rendering the template `lead-pipeline` as json, with the reader's rights, and pipelinq SHALL carry no code of its own that computes these figures.

#### Scenario: The screen shows the engine's figures

- **GIVEN** the lead pipeline report in pipelinq
- **WHEN** a user opens it or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The old report code is gone

This scenario holds once the second PR of the change (the removal of `RapportageService`) has merged.

- **GIVEN** pipelinq main after this change
- **WHEN** the tree is searched for `RapportageController`, `RapportageService` and the route `/api/rapportage/pipeline-stats`
- **THEN** they no longer exist, and gate-119's count for the app is not higher
