## ADDED Requirements

### Requirement: The customer 360 analytics are an engine report template
Pipelinq SHALL ship the customer 360 analytics as the report template `customer-360` in its register configuration, rendered by OpenRegister's report engine, and SHALL carry no analytics computation of its own.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of objects and the figures the old customer 360 analytics code produces for it
- **WHEN** the template `customer-360` renders through the engine for the same period and filters
- **THEN** every figure equals the old output, or the proposal names each deliberate difference

#### Scenario: The screen and the route read the engine
- **GIVEN** the customer 360 analytics in pipelinq
- **WHEN** a user opens them or a caller asks for their figures or an export
- **THEN** the figures come from the engine's json render or its csv, xlsx, ods, html and pdf writers, exports and schedules are the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone
- **GIVEN** pipelinq main after this change
- **WHEN** the tree is searched for `AnalyticsService` and `AnalyticsController`
- **THEN** they no longer exist, and the `/api/analytics/*` routes are removed or answer from the engine render
