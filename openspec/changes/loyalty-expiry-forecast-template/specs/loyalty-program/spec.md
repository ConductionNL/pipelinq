## MODIFIED Requirements

### Requirement: Programme Reporting Dashboard (REQ-LOY-008)
The expiry forecast of a loyalty programme SHALL come from the report template `loyalty`: the points and the number of accounts whose last activity is before the cutoff of the programme's inactivity policy and that still hold points. Pipelinq SHALL NOT sum account balances in its own code for the forecast.

#### Scenario: The template gives the same forecast
- **GIVEN** a programme with an `inactivityMonths` policy and accounts, some last active before the cutoff with a positive balance, some recently active, some empty, some without an activity date
- **WHEN** the `loyalty` template renders with `expiryCutoff` set to the cutoff day
- **THEN** the points and accounts equal what `LoyaltyReportingService::getExpiryForecast` returned for the same fixture

#### Scenario: The route answers from the engine
- **GIVEN** pipelinq after this change
- **WHEN** the tree is searched for `getExpiryForecast`
- **THEN** it no longer exists in `LoyaltyReportingService`, and the expiry route answers from the engine's render

#### Scenario: No policy forecasts nothing
- **GIVEN** a programme whose expiry policy is not `inactivityMonths`
- **WHEN** the forecast is asked for
- **THEN** it answers zero points and zero accounts
