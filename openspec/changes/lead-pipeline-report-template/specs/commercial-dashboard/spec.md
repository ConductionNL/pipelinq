## ADDED Requirements

### Requirement: The lead pipeline report is an engine template

Pipelinq SHALL ship the lead pipeline report as the report template `lead-pipeline` over `lead`, so OpenRegister's report engine computes, exports and schedules it with the reader's rights, and every figure SHALL equal the figure the old `RapportageService` gives for the same leads, except the differences the change names.

#### Scenario: The template gives the old figures

- **GIVEN** a fixture of leads and the figures the current lead pipeline report code produces for it
- **WHEN** the template `lead-pipeline` renders through the engine for the same period and filters
- **THEN** every figure equals the old output, or the OpenSpec change names each deliberate difference
