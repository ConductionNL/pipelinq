## ADDED Requirements

### Requirement: The Blast performance page is a declared dashboard

The page `BlastPerformance` on `/blasts/performance` SHALL be declared in the manifest as a `type: "dashboard"` page, not a routed `type: "custom"` page. It SHALL have a period page filter `days` that feeds every widget, two stat widgets bound to `GET /apps/pipelinq/api/blasts/performance` (attributed deals and attributed value), and one tabs widget with the tabs Overview, A/B testing and Attribution to deals, each a registered widget that reads the same answer. The overview SHALL be sortable and downloadable as `blast-performance.csv`; the A/B tab SHALL show the server's verdict and withhold it until the test is final; the Attribution tab SHALL show attributed deals and value per blast and the site traffic per campaign. The endpoint SHALL accept `days`, the number of days back from today the period starts, when `from` is empty, and SHALL answer each blast's unsubscribed count in the overview.

#### Scenario: The page is manifest config
@e2e tests/e2e/spec-coverage/marketing.spec.ts

- **GIVEN** the page `BlastPerformance` on `/blasts/performance`
- **WHEN** it loads
- **THEN** the manifest declares it as a dashboard with three tabs and stat widgets, and `BlastPerformanceDashboardView` is no longer a routed custom page

#### Scenario: Every function of the old page is still reachable
@e2e tests/e2e/spec-coverage/marketing.spec.ts

- **GIVEN** the converted page
- **WHEN** a user with the CRM capability opens it
- **THEN** the overview sorts and downloads, the A/B tab shows the verdict of each pair once final, and the Attribution tab shows deals, value and site traffic, behind the same rights check as the endpoint

#### Scenario: A period given as days back
@e2e exclude covered by BlastPerformanceControllerTest::testDaysBackBecomeTheStartOfThePeriod (phpunit): days back become the start of the period and leave the end open

- **GIVEN** `days=30` and no `from`
- **WHEN** the endpoint answers
- **THEN** only blasts sent in the last 30 days are counted
