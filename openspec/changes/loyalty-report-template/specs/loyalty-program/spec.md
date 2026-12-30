## MODIFIED Requirements

### Requirement: Programme Reporting Dashboard (REQ-LOY-008)
The loyalty programme report SHALL be the report template `loyalty`, shipped in pipelinq's register configuration and rendered by OpenRegister's report engine with the programme as a required run-time parameter and an optional `from`..`to` window. The screen, the reporting routes, the exports and the schedules SHALL read the engine's render, and the caller's read rights SHALL limit what is counted. Pipelinq SHALL NOT compute these figures in its own code.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of loyalty accounts and ledger entries of one programme, and the figures the old `LoyaltyReportingService` produces for it
- **WHEN** the template `loyalty` renders through the engine for the same programme and period
- **THEN** activeAccounts, tierDistribution, outstandingPoints, pointsIssued, pointsRedeemed, pointsExpired, breakagePercent, redemptionRate and estimatedLiability equal the old output

#### Scenario: The screen and the route read the engine
- **GIVEN** the loyalty report in pipelinq
- **WHEN** a user opens it or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone
- **GIVEN** pipelinq main after this change
- **WHEN** the tree is searched for `LoyaltyReportingService` and `LoyaltyReportingController`
- **THEN** they no longer exist, their routes are removed or answer from the engine render, and gate-119's count for the app is not higher
