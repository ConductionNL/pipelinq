## ADDED Requirements

### Requirement: One endpoint answers the blast performance overview

`GET /apps/pipelinq/api/blasts/performance` SHALL answer the Blast performance page in one read, for the blasts whose send moment (`sentAt`, else `completedAt`, else `scheduledFor`) falls in the optional period `from`..`to` (`YYYY-MM-DD`, both inclusive, UTC). The answer SHALL have `overview`, one row per blast with its id, name, segment name, status, sent, delivered, opens, clicks and the open and click rate over delivered; `abTests`, one row per A/B pair (a blast and the first variant that names it in `abVariantOf`) with both variants' delivered and clicks, the chi-square p-value, the variant with the higher click rate, whether the difference is significant (p < 0.05) and whether the verdict is final, meaning at least 500 delivered per variant and both sent at least 24 hours ago; and `attribution`, the attributed deals and value per blast that brought any, and their totals with the currency. The p-value SHALL equal `chiSquarePValue()` in `src/services/abTest.js` for the same counts. Only blasts the caller may read SHALL be counted, behind the same CRM check as the per-blast `performance` and `attribution` endpoints.

#### Scenario: The overview answers the blasts of the period
@e2e exclude covered by BlastControllerTest::testPerformanceOverviewAnswersTheSeededBlastsOfThePeriod and BlastPerformanceOverviewTest (phpunit): an API aggregate with no page of its own yet; the page moves onto it in pipelinq#6988.

- **GIVEN** sent blasts in the period
- **WHEN** `GET /apps/pipelinq/api/blasts/performance?from=&to=` is called
- **THEN** the answer has `overview`, `abTests` and `attribution` as described, and a blast sent outside the period is not in it

#### Scenario: The server p-value equals the browser's
@e2e exclude covered by AbTestStatisticsTest::testThePValueEqualsTheBrowsers (phpunit): fixed fixtures computed with src/services/abTest.js.

- **GIVEN** the same blasts
- **WHEN** the p-value is computed on the server
- **THEN** it equals `chiSquarePValue()` in `src/services/abTest.js` for the same counts

#### Scenario: A blast the caller cannot read is not counted
@e2e exclude covered by BlastPerformanceOverviewTest::testAttributionSumsTheListedBlastsOnly and BlastControllerTest::testPerformanceOverviewRefusesCallersWithoutTheCrmCapability (phpunit).

- **GIVEN** a user without read rights on a blast
- **WHEN** the endpoint answers
- **THEN** that blast is not counted, as the per-blast `performance` and `attribution` endpoints already do
