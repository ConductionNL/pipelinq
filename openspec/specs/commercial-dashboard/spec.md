---
status: done
---

# commercial-dashboard Specification

## Purpose
Provides a commercial overview dashboard as the default landing page, showing revenue, won value, win rate, average deal size, weighted forecast, and open pipeline value alongside trend charts and closing-soon/recently-won deal tables. Backed by an authenticated analytics endpoint and a seeded demo dataset, it splits commercial KPIs from the operational widgets, which move to a dedicated Operational overview.

## Requirements

### Requirement: Commercial overview KPI endpoint

`AnalyticsService::getCommercialOverview(period)` SHALL return, for
the trailing window of `period` (week/month/quarter/year): revenue
(settled POS turnover plus won-deal value closed in the window), won
value, win rate (won / (won+lost) closed in the window), average won
deal size, weighted forecast (sum over open leads of value ×
probability), and open pipeline value (sum of value over open
leads). It SHALL include a `previousPeriod` block with the windowed
figures for the preceding equal-length window. An unknown period
SHALL raise `InvalidArgumentException`.

#### Scenario: Commercial overview computes the six figures
@e2e exclude covered by Customer360CommercialFiguresTest::testTheSixFiguresOfTheOverview (phpunit): revenue 4400, wonValue 4000, winRate 66.7, avgDealSize 2000, weightedForecast 2750 and openPipelineValue 7000 are returned with a previousPeriod block.

- **GIVEN** leads with mixed status/value/probability and settled
  POS transactions in the window
- **WHEN** `getCommercialOverview('month')` is called
- **THEN** it returns revenue, wonValue, winRate, avgDealSize,
  weightedForecast and openPipelineValue plus a previousPeriod block

#### Scenario: Unknown period rejected
@e2e exclude covered by Customer360CommercialFiguresTest::testUnknownPeriodAndMissingRowsSectionAreRefused (phpunit): the commercial figures for the period 'decade' raise InvalidArgumentException ('Invalid period').

- **GIVEN** an unsupported period string
- **WHEN** `getCommercialOverview('decade')` is called
- **THEN** an InvalidArgumentException is raised

### Requirement: Commercial trend metrics

`AnalyticsService::getTrends(metric, period)` SHALL support four new
metrics in addition to the existing ones: `revenue` (time-bucketed
settled-POS turnover plus won-deal value), `pipeline-by-stage` (open-
lead value summed per pipeline stage, ordered by stage order),
`revenue-by-product-category` (POS line revenue grouped by the linked
product's category, unresolved lines under "Other"), and
`top-customers` (won-deal plus POS revenue grouped by client, the top
eight by value). Each SHALL return the established
`{ metric, period, series: [{ date, value }] }` envelope where
breakdown metrics carry the label in `date`.

#### Scenario: Pipeline-by-stage sums open-lead value per stage
@e2e exclude covered by Customer360ReportServiceTest::testPipelineByStageInStageOrder (phpunit): the pipeline-by-stage series has one entry per stage with the summed open value, in stage order.

- **GIVEN** open leads across several pipeline stages
- **WHEN** `getTrends('pipeline-by-stage', 'quarter')` is called
- **THEN** the series has one entry per stage with the summed open
  value, ordered by stage order

#### Scenario: Revenue-by-category buckets unresolved lines under Other
@e2e exclude covered by CommercialAnalyticsServiceTest::testRevenueByCategoryBucketsOther (phpunit): the line with no resolvable category is summed under Other (50) next to Drinks and Food.

- **GIVEN** POS lines, some linked to categorised products and some
  with no resolvable category
- **WHEN** `getTrends('revenue-by-product-category', 'month')` is
  called
- **THEN** unresolved-line revenue is summed under an "Other" entry

### Requirement: Commercial analytics endpoint

The app SHALL expose `GET /api/analytics/commercial?period=…`
returning `getCommercialOverview`, available to any authenticated
user, returning a static error envelope (never the raw exception)
on invalid period (400) or OpenRegister outage (500).

#### Scenario: Endpoint returns the commercial overview
@e2e exclude covered by tests/Unit/Service/Customer360ReportServiceTest.php::testRealisedCommercialFiguresForBothWindows (phpunit)

- **GIVEN** an authenticated user
- **WHEN** they GET `/api/analytics/commercial?period=month`
- **THEN** the JSON body carries the six commercial figures

### Requirement: Commercial dashboard is the default landing

The dashboard at route `/` SHALL be the Commercial overview: a six-
tile KPI strip (revenue, won value, win rate, average deal size,
weighted forecast, open pipeline value), the four commercial charts,
and the two deal tables. It SHALL inherit the dashboard date-range
and Refresh action. The date-range header SHALL render as a compact
pills control (`dateRange.control: "pills"`) — a segmented preset
toggle (Last 7 / 30 / 90 / 365 days) rather than a select plus two
date inputs. The KPI strip, charts, and tables SHALL be laid out
without a dead vertical gap: the charts SHALL sit directly below the
KPI rows. The currency-formatted KPIs SHALL format in the configured
reporting currency via the `@config.currency` token (default `EUR`).

#### Scenario: Commercial dashboard renders KPIs and charts

- **GIVEN** seeded commercial data
- **WHEN** the user opens `/`
- **THEN** the KPI strip shows six currency/percentage figures (currency
  figures in the configured reporting currency) and the
  revenue, pipeline-by-stage, product-category and top-customer
  charts render

#### Scenario: date range is a compact pills control

- **GIVEN** the Commercial overview
- **WHEN** the date-range header renders
- **THEN** it shows a segmented pill row of presets (Last 7 / 30 / 90
  / 365 days) with the active preset highlighted, and no "Range preset"
  select or bare `YYYY-MM-DD` date inputs are shown
- **AND** clicking a pill changes the dashboard's active date range

#### Scenario: charts sit directly below the KPI rows

- **GIVEN** the Commercial overview
- **WHEN** the dashboard renders
- **THEN** the chart row begins immediately after the KPI rows with
  no empty grid rows between them

### Requirement: Operational dashboard preserved

The app SHALL preserve every widget on the pre-change Dashboard
(open leads, open requests, pipeline value, overdue, lead conversion,
avg resolution, contact volume, satisfaction, leads-over-time,
requests-by-category, requests-by-status, complaints, my work,
client overview, billing categories, Navi, report export, knowledge
base) on a dedicated Operational overview dashboard reachable from
the navigation.

#### Scenario: Operational widgets reachable after the split

- **GIVEN** the dashboard split
- **WHEN** the user opens the Operational overview from the nav
- **THEN** all the previous dashboard widgets are present

### Requirement: Deals tables from cached leads

The "closing soon" and "recently won/lost" tables SHALL derive from
the client-side cached lead dataset (no dedicated endpoint): closing
soon lists open leads ordered by expected close date ascending;
recently won/lost lists won/lost leads ordered by close recency.

#### Scenario: Closing-soon lists open leads by close date

- **GIVEN** open leads with various expected close dates
- **WHEN** the Commercial dashboard loads
- **THEN** the closing-soon table lists them earliest-due first

### Requirement: Commercial demo seed

The repository SHALL provide a committed, idempotent seed script that
populates a coherent commercial story (clients, staged pipeline with
leads of varying value/probability/status, product catalogue with
categories, POS transactions with product-linked lines settled across
the trailing year) so every Commercial dashboard widget renders non-
empty.

#### Scenario: Seed populates a meaningful commercial dashboard
@e2e exclude operator CLI tooling, exercised manually + by seeded fixtures

- **GIVEN** a running Nextcloud with pipelinq
- **WHEN** the operator runs `scripts/seed-demo-commercial.py`
- **THEN** every Commercial dashboard widget renders non-empty data

### Requirement: Dashboard currency KPIs format with the configured reporting currency

Every currency-formatted dashboard KPI (stat / gauge / endpoint-source tile whose
`format.style == "currency"`) MUST render its figure in the reporting currency the
setup wizard captured, NOT a hard-coded `EUR`. The reporting currency is the
pipelinq `currency` app-config key (`EUR` / `USD` / `GBP` / `CHF`), set by the
first-time setup wizard.

The currency MUST reach the dashboard via the `@conduction/nextcloud-vue`
`@config.<key>` token: each such tile's `format.currency` MUST be
`"@config.currency"`. The backend MUST expose the configured currency to the SPA as
a `config` initial state (`{ currency: <code> }`, default `EUR` when unset), and the
manifest renderer MUST seed it onto each dashboard page so `CnDashboardPage` provides
it as `cnAppConfig` to its stat widgets. When the key is unset the token MUST fall
back to its literal default (`EUR`).

Non-currency formats (number / percent) and `type: "index"` table-column currency
formats (which are rendered by `CnDataTable`, outside the dashboard `@config`
resolver) are out of scope and MUST NOT carry an unresolved `@config.*` token.

**Feature tier**: MVP

#### Scenario: USD-configured instance formats KPIs as dollars
@e2e exclude covered by reportingCurrency.spec.js::formatEur uses the reporting currency, not EUR (vitest): with USD configured the KPI formatter writes dollars and no euro amount.

- **GIVEN** the reporting currency app-config key is `USD`
- **WHEN** the user opens the Commercial overview dashboard
- **THEN** the Revenue, Won Value, Weighted Forecast, Recurring revenue and
  Pipeline coverage figures render with the `$` / USD currency symbol
- **AND** no figure renders with `€`

#### Scenario: EUR-configured instance formats KPIs as euros
@e2e exclude covered by reportingCurrency.spec.js::writes euros for an EUR-configured instance (vitest): the KPI formatter writes euros.

- **GIVEN** the reporting currency app-config key is `EUR`
- **WHEN** the user opens the Commercial overview dashboard
- **THEN** the same KPIs render with the `€` / EUR currency symbol

#### Scenario: Unconfigured instance falls back to EUR
@e2e exclude covered by reportingCurrency.spec.js::falls back to euros when unset and never prints the config placeholder (vitest): an unset or placeholder currency reads as euros.

- **GIVEN** the reporting currency app-config key is unset (the setup wizard has not run)
- **WHEN** the user opens any dashboard with currency KPIs
- **THEN** the currency figures render with the `€` / EUR default
- **AND** no literal `@config.currency` string leaks into a KPI value

### Requirement: The weighted forecast uses each lead's win chance (REQ-PNT-001)

The weighted forecast SHALL be the sum over open leads of the lead value times
its win chance. A lead's win chance SHALL be its `qualificationScore` read as a
percentage, clamped to 0-100. A lead without a score SHALL count as 0. The
`probability` field SHALL NOT feed any forecast figure. The per-stage weighted
value in the reports SHALL use the same win chance. Lists that show a lead's
chance SHALL label it "Win chance".

#### Scenario: A scored tender adds to the forecast
@e2e exclude covered by Customer360CommercialFiguresTest::testAScoredTenderAddsItsWeightedValue (phpunit): an open lead worth 250000 with qualification score 65 and no probability adds 162500 to the weighted forecast.

- GIVEN an open lead worth 250000 with qualification score 65 and no probability
- WHEN the sales manager opens the dashboard
- THEN the weighted forecast includes 162500 for that lead

#### Scenario: A stray probability does not count
@e2e exclude covered by Customer360CommercialFiguresTest::testAnUnscoredLeadWithoutAStageAddsNothing (phpunit): an open lead worth 1000 without a qualification score and without a pipeline stage adds 0 to the weighted forecast; the list the engine reads carries no probability field, so a stray one cannot count. A lead in a pipeline stage without a score is weighed by that stage's chance (testCommercialCombinesTheSections).

- GIVEN an open lead worth 1000 with no qualification score and no pipeline stage
- WHEN the forecast is computed
- THEN that lead adds 0

### Requirement: Revenue figures count won deals only (REQ-PNT-002)

The charts "Revenue over time", "Revenue by source" and "Top customers by
revenue" SHALL count won leads only. "Pipeline by stage" SHALL count open
leads only.

#### Scenario: An open tender is not revenue

- GIVEN an open tender lead for Gemeente Rotterdam worth 120000
- WHEN the sales manager reads "Top customers by revenue"
- THEN Gemeente Rotterdam does not appear for that lead

### Requirement: The pipeline gauge measures against your own target (REQ-PNT-003)

The "Open pipeline vs target" gauge SHALL format amounts in the reporting
currency and SHALL read its target from the app setting `pipeline_target`,
which an administrator sets on the forecast settings screen. With no target
set, the gauge SHALL say so and SHALL NOT show a percentage.

#### Scenario: An administrator sets a target

- GIVEN the reporting currency is USD
- WHEN the administrator sets the open pipeline target to 750000
- THEN the gauge shows the open pipeline against USD 750,000

#### Scenario: No target yet

- GIVEN no open pipeline target is set
- WHEN the sales manager opens the dashboard
- THEN the gauge reads "Open pipeline (no target set)" and shows no percentage

### Requirement: Money shows in the reporting currency (REQ-RF-001)

An amount that is not tied to one object SHALL show in the reporting
currency chosen in setup (`currency` app config). An amount tied to an
object SHALL show in that object's own currency, and in the reporting
currency when the object has none. No money display in the CRM, forecast or
booking surfaces SHALL hardcode EUR.

#### Scenario: My Work shows a lead value in the chosen currency
@e2e exclude covered by reportingCurrency.spec.js::shows a lead without a currency of its own in the chosen currency (vitest): formatMoney writes USD when setup chose USD.

- GIVEN setup chose USD as the currency
- AND a lead worth 1000 without a currency of its own
- WHEN the user opens My Work
- THEN the lead shows its value as a USD amount

#### Scenario: A service keeps its own currency
@e2e exclude covered by reportingCurrency.spec.js::objectCurrency uses the row currency, else the reporting currency (vitest): the services price column formats with the row's own GBP.

- GIVEN a service priced 25 in GBP
- WHEN the user opens the services list
- THEN the price shows as a GBP amount

#### Scenario: Blast attribution follows the deal
@e2e exclude covered by AttributionServiceTest::testAttributionCurrencyFollowsTheDealOrTheReportingCurrency (phpunit): with USD chosen in setup, a deal without a currency is attributed in USD, a deal with its own currency in that one (GBP), and the summary reads USD.

- GIVEN setup chose USD and a won deal without a currency
- WHEN a blast is linked to the deal
- THEN the attribution record carries USD

### Requirement: The commercial overview counts the deals behind its figures

The commercial overview SHALL return `wonCount` and `lostCount` for the window (and in `previousPeriod`),
`openCount` and `scoredOpenCount` for the open pipeline, and `wonShareOfOpen`, the won value as a whole percentage of
the open value (null when nothing is open).

#### Scenario: Two won, one lost, four open of which three scored
@e2e exclude covered by Customer360CommercialFiguresTest::testOpenCountsTheDealsBehindItsFigures (phpunit): the overview returns wonCount 2, lostCount 1, openCount 4 and scoredOpenCount 3.

- **WHEN** the window holds two won deals and one lost deal, and four leads are open, three with a qualification score
- **THEN** the overview returns `wonCount` 2, `lostCount` 1, `openCount` 4 and `scoredOpenCount` 3

### Requirement: The commercial overview gives the pipeline cover

With a pipeline target set, the overview SHALL return `targetRemaining`, the target less the won value of the window
(not below 0), and `pipelineCover`, the open value over that remainder to one decimal. Without a target both SHALL be
null; with the target met `pipelineCover` SHALL be null.

#### Scenario: Target 9000, won 4000, open 7000
@e2e exclude covered by Customer360CommercialFiguresTest::testTheCoverAgainstATargetOf9000 (phpunit): with target 9000, won 4000 and open 7000, targetRemaining is 5000 and pipelineCover is 1.4.

- **WHEN** the target is 9000, the window's won value 4000 and the open value 7000
- **THEN** `targetRemaining` is 5000 and `pipelineCover` is 1.4

### Requirement: A lead without a score weighs by its stage's win chance

The weighted forecast MUST weigh an open lead by its `qualificationScore` (0-100,
clamped) when it has one, else by the `probability` (0-100, clamped) of its stage
in its pipeline's `stages`, else by 0.

#### Scenario: an unscored lead in a stage with a chance
@e2e exclude covered by CommercialAnalyticsServiceTest::testALeadWeighsByItsScoreElseByItsStagesWinChance (phpunit): an open lead of 10000 without a score in stage Voorstel (probability 50) adds 5000 to the weighted forecast.

- **GIVEN** an open lead of 10000 without a qualification score, in stage "Voorstel" of a pipeline whose stage "Voorstel" has probability 50
- **WHEN** the commercial overview computes the weighted forecast
- **THEN** the lead adds 5000

#### Scenario: a scored lead
@e2e exclude covered by CommercialAnalyticsServiceTest::testALeadWeighsByItsScoreElseByItsStagesWinChance (phpunit): with qualification score 20 the lead adds 2000, not the stage's 5000.


- **GIVEN** the same lead with qualification score 20
- **WHEN** the forecast is computed
- **THEN** the lead adds 2000, the stage's chance is not used

### Requirement: A lead records when it was won and when it closed

The lead's `win` transition MUST stamp `wonAt` and `closedAt` with the moment of the
transition, `lose` MUST stamp `closedAt` (and leave `wonAt` empty), and `reopen` MUST
clear both. The stamps are declared on the lifecycle (`set-fields`, `@now`), so they
run for every way the status changes.

#### Scenario: a lead is won
@e2e exclude covered in part by tests/Unit/Settings/LeadClosingStampsTest.php::testWinningStampsBothDates (phpunit): the win transition declares a set-fields action that stamps wonAt and closedAt with @now; the lifecycle engine that runs the declaration is OpenRegister's and is not run here

- **GIVEN** an open lead
- **WHEN** it is closed as won
- **THEN** `wonAt` and `closedAt` hold the moment it was won

#### Scenario: a won lead is reopened
@e2e exclude covered in part by tests/Unit/Settings/LeadClosingStampsTest.php::testReopeningClearsTheDatesAndTheReason (phpunit): the reopen transition declares a set-fields action that sets wonAt and closedAt to null; the lifecycle engine that runs the declaration is OpenRegister's and is not run here

- **GIVEN** a won lead with `wonAt` and `closedAt`
- **WHEN** it is reopened
- **THEN** `wonAt` and `closedAt` are empty

#### Scenario: a lead closed before the stamps existed
@e2e exclude covered by BackfillLeadCloseDatesTest::testNothingSetIsOverwrittenAndOpenLeadsAreSkipped (phpunit): the repair step fills a missing wonAt or closedAt from stageEnteredAt (or the last update when that is unknown), leaves a date that is already set as it is, and skips open leads.

- **GIVEN** a won or lost lead without `closedAt` (or a won lead without `wonAt`)
- **WHEN** the app's repair steps run
- **THEN** the missing date holds the moment the lead entered its stage, or its last update when that is unknown
- **AND** a date that is already set is left as it is

### Requirement: A lost lead records why it was lost

A lead MUST carry `lostReason`, one of `price`, `competitor`, `timing`, `no_budget`,
`no_decision`, `requirements` or `other`, and `lostReasonNote`, free text. The app MUST
ask for both when a lead is marked lost, as inputs of the `lose` transition, and MUST
NOT require them, so a lead closed by a tool or a stage move without a reason still
closes. `win` and `reopen` MUST clear both.

#### Scenario: a lead is lost to a competitor
@e2e exclude covered in part by LeadClosingStampsTest::testLosingStampsTheCloseDateAndRequiresNoReason (phpunit): the lose transition sets closedAt to the moment it runs and takes lostReason (with the competitor option) and lostReasonNote as optional inputs; the lifecycle engine that stores the supplied values is OpenRegister's and is not run here.

- **GIVEN** an open lead
- **WHEN** it is marked lost with reason `competitor` and the note "Koos voor een SaaS-pakket"
- **THEN** the lead holds `lostReason` `competitor` and that note, and `closedAt` the moment it was lost

#### Scenario: a lost lead is reopened
@e2e exclude covered in part by tests/Unit/Settings/LeadClosingStampsTest.php::testReopeningClearsTheDatesAndTheReason (phpunit): the reopen transition declares a set-fields action that sets lostReason and lostReasonNote to null; the lifecycle engine that runs the declaration is OpenRegister's and is not run here

- **GIVEN** a lost lead with a lost reason
- **WHEN** it is reopened
- **THEN** `lostReason` and `lostReasonNote` are empty

#### Scenario: a lead is lost without a reason
@e2e exclude covered in part by tests/Unit/Settings/LeadClosingStampsTest.php::testLosingStampsTheCloseDateAndRequiresNoReason (phpunit): the lose transition declares closedAt stamped with @now and asks for the reason and note as inputs that are not required; the lifecycle engine that runs the declaration is OpenRegister's and is not run here

- **GIVEN** an open lead
- **WHEN** it is marked lost and the reason is left empty
- **THEN** the lead is lost with `closedAt` set and no `lostReason`

### Requirement: The lead pipeline screen reads the engine template

The lead analytics screen SHALL take its figures from OpenRegister's report engine rendering the template `lead-pipeline` as json, with the reader's rights, and pipelinq SHALL carry no code of its own that computes these figures.

#### Scenario: The screen shows the engine's figures
@e2e tests/e2e/event-wiring.spec.ts

- **GIVEN** the lead pipeline report in pipelinq
- **WHEN** a user opens it or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The old report code is gone
@e2e exclude an absence of code is not a user journey; tests/Unit/Service/LeadPipelineParityTest.php holds the template to the figures the removed code gave

- **GIVEN** pipelinq main after this change
- **WHEN** the tree is searched for `RapportageController`, `RapportageService` and the route `/api/rapportage/pipeline-stats`
- **THEN** they no longer exist, and gate-119's count for the app is not higher
