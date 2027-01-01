# forecasting Specification (delta)

## MODIFIED Requirements

### Requirement: The forecast trend is a declared page over one endpoint

The Forecast trend page SHALL be a manifest dashboard page whose widgets all read `GET /api/forecast/trend`. The endpoint SHALL answer the weekly series, the week-on-week commit movements, the deals that slipped out of the current quarter and last quarter's accuracy per seller in one response, for the current fiscal quarter resolved on the server, scoped to one rep when `ownerId` is given. The page SHALL keep every figure and table the hand-written view showed.

#### Scenario: The trend answers the current quarter without a period from the client
@e2e exclude covered by ForecastTrendServiceTest::testTheCurrentQuarterIsResolvedOnTheServer (phpunit).

- **GIVEN** snapshots for the current quarter
- **WHEN** the page asks for the trend without a period
- **THEN** the answer names the current quarter and holds its weekly series in date order

#### Scenario: The series sums the snapshots of one week
@e2e exclude covered by ForecastTrendServiceTest::testTheSeriesSumsSnapshotsByDate (phpunit).

- **GIVEN** two seller snapshots on the same Monday
- **WHEN** the trend is read
- **THEN** that week has one point with the summed closed-won, commit, best-case and pipeline amounts

#### Scenario: A commit that moved since last week is listed with the seller's name
@e2e exclude covered by ForecastTrendServiceTest::testACommitMovementNamesTheSeller (phpunit).

- **GIVEN** a seller whose commit rose between the last two snapshots
- **WHEN** the trend is read
- **THEN** the movements hold one row for them, direction `into`, the amount moved and their display name

#### Scenario: Accuracy compares the first commit with what closed
@e2e exclude covered by ForecastTrendServiceTest::testAccuracyIsTheFirstCommitAgainstWhatClosed (phpunit).

- **GIVEN** a closed previous quarter
- **WHEN** the trend is read
- **THEN** each seller has a row with their week-one commit, what they won and the score

#### Scenario: A rep scopes the whole page
@e2e exclude covered by ForecastControllerTest::testTheTrendIsScopedToOneRep (phpunit).

- **GIVEN** the reps select is set to one rep
- **WHEN** the page reloads
- **THEN** every widget shows that rep's figures only, from one request

#### Scenario: The Forecast page still shows the trend
@e2e exclude covered by a manifest assertion in tests/vitest/forecastTrendManifest.spec.js (vitest) once the page is declared (story 6987).

- **GIVEN** the Forecast page at a chosen level
- **WHEN** the trend tab is open
- **THEN** it shows the same series, movements, slips and accuracy for that level
