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
- **THEN** `AnalyticsService` no longer exists, and `AnalyticsController` is only the route adapter that checks the CRM privilege and answers from the engine render

## MODIFIED Requirements

### Requirement: Funder Reporting Export Panel (REQ-DASH-020)
The Operational dashboard MUST include a "Report export" card (`ReportExportPanel.vue`), as board PqOperations draws it: one line of explanation and a CSV and a PDF button, both exporting the dashboard's figures for the period chosen at the top of the page, written by the report engine. There is nothing to configure in the card.

#### Scenario: The card shows one line and two exports
- WHEN the Operational dashboard loads
- THEN the Report export card MUST show "Export these figures for the chosen period." and a CSV and a PDF button
- AND it MUST offer no entity, period or format picker of its own

#### Scenario: CSV exports the figures for the chosen period
- GIVEN a period is chosen at the top of the dashboard
- WHEN the user presses CSV
- THEN the frontend MUST read `GET /api/analytics/export?format=csv` for that period
- AND download `pipelinq-report-<period>.csv`, the engine's csv render of the `customer-360` template

#### Scenario: PDF is the engine's pdf render
- GIVEN a period is chosen at the top of the dashboard
- WHEN the user presses PDF
- THEN the frontend MUST read `GET /api/analytics/export?format=pdf` for that period
- AND download `pipelinq-report-<period>.pdf`, the engine's pdf render of the `customer-360` template

#### Scenario: Report export widget registration
- WHEN the dashboard initializes
- THEN the Report export card MUST be registered as `widget-id: "report-export"` in `CnDashboardPage`
- AND it MUST span 6 columns, beside the other half-width cards
- AND it MUST appear below the analytics figures (lead conversion, average resolution, contact volume) in the default layout

