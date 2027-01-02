---
status: done
---

# Pipeline Insights Specification

## Purpose

Add temporal, financial, and analytical context to pipeline views so users can spot bottlenecks, prioritize overdue items, forecast revenue, and see conversion metrics at a glance. This spec covers both the real-time visual indicators on pipeline views and the analytical dashboard components for pipeline performance tracking.

**Feature tier:** V1 (visual indicators), Enterprise (analytics and forecasting)

**Competitor context:** EspoCRM provides pipeline analytics via its Reports add-on ($95/year) with funnel charts, won/lost analysis, and forecast reports. Twenty CRM has basic dashboards (6 widget types, beta) without pipeline-specific analytics. Krayin CRM provides pipeline probability fields on stages but no built-in analytics dashboard. This spec positions Pipelinq to match EspoCRM's analytics while being included in the base product.

---

## Requirements

### Requirement: Stage Revenue Summary [V1]

Each kanban column header MUST display the total EUR value of leads in that stage.

#### Scenario: Stage header shows total value
- GIVEN a pipeline stage contains leads with value fields
- WHEN the kanban board is displayed
- THEN each stage column header MUST show the summed value formatted using the pipeline's `totalsLabel` setting (e.g., "EUR X.XXX")
- AND stages with zero total value MUST show "EUR 0" (or equivalent with configured label)

#### Scenario: Requests do not contribute to stage value
@e2e exclude covered by tests/vitest/pipelineBoardLogic.spec.js 'sums only items whose mapping has a totalsProperty, so a request adds nothing to the stage value' (vitest, run green locally; mutation-checked).
- GIVEN a mixed pipeline has both leads and requests in a stage
- WHEN the stage revenue is calculated
- THEN only entities with a configured `totalsProperty` in `propertyMappings` MUST be summed
- AND entities without a totalsProperty (e.g., requests) MUST contribute EUR 0

#### Scenario: List view shows value column
@e2e exclude covered by tests/vitest/pipelineBoardRendered.spec.js 'shows each item value in the list, an em-dash for a lead without one, and sorts on it' (vitest): the list has a Value column with each item's value, a lead without a value shows an em-dash, and a click on the Value header sorts ascending and a second click descending
- GIVEN the pipeline is in list view mode
- THEN the Value column MUST be present and show individual item values
- AND leads without a value MUST show an em-dash
- AND the value MUST be sortable by clicking the column header

#### Scenario: Value includes product-calculated totals
@e2e exclude covered by LineRollUpTest::testALeadLineWritesTheLeadValue and testALeadWithoutLinesKeepsItsTypedValue (phpunit): a lead's product lines write their total (3000) into the lead's calculatedValue and value, and a lead without lines keeps its typed value; LeadServiceTest::testPipelineForecastGroupsByStageAndSumsWeightedValue sums each open lead's stored value into its stage total (45000 and 18000, 63000 together).
- GIVEN a lead with a value auto-calculated from LeadProduct line items
- WHEN the stage revenue is computed
- THEN the lead's current value (whether manual or product-calculated) MUST be included in the stage total

---

### Requirement: Stale Lead Detection [V1]

Leads that have not been modified for 14 or more days MUST be visually flagged as stale.

#### Scenario: Stale badge on kanban card
@e2e exclude covered by pipelineAging.spec.js::compares the age to the threshold inclusively (vitest): a lead is stale from 14 days; the board card shows the 'Stale' text for it.
- GIVEN a lead's `_dateModified` is 14 or more days ago
- WHEN the kanban board is displayed
- THEN the lead card MUST show a "Stale" badge with an amber/orange color
- AND the badge text MUST be "Stale"

#### Scenario: Stale badge in list view
@e2e exclude covered by tests/vitest/pipelineBoardRendered.spec.js 'draws the list view with one row per item, its stage, value and age' (vitest): the list row of a lead that is 20 days old reads "Lead c Stale" and carries the age badge 20d
- GIVEN a lead is stale (14+ days since modification)
- WHEN the list view is displayed
- THEN the lead row MUST show a "Stale" badge inline with the title

#### Scenario: Non-stale items show no badge
- GIVEN a lead was modified less than 14 days ago
- THEN no stale indicator MUST be shown

#### Scenario: Only leads can be stale
@e2e exclude covered by pipelineAging.spec.js 'only ages leads' (vitest): isStale is true for an old lead and false for an equally old request.
- GIVEN a request has not been modified for 14+ days
- THEN no stale badge MUST be shown (stale detection is lead-only, enforced by `isStale()` in `pipelineUtils.js`)

#### Scenario: Stale threshold configurability
@e2e exclude covered in part by tests/vitest/pipelineAging.spec.js 'reads a positive configured value' and 'falls back to 14 for missing, zero, negative or unparseable values' (vitest): the threshold is read from the configuration, 14 by default. The threshold is one app setting, not one per pipeline as this scenario says. Not asserted: that a changed setting takes effect at once on the board
- GIVEN the admin settings for Pipelinq
- THEN the stale threshold (default: 14 days) SHOULD be configurable per pipeline
- AND changing the threshold MUST immediately affect which leads appear as stale

---

### Requirement: Aging Indicator [V1]

Pipeline cards MUST show how many days the item has been in its current stage (approximated by days since last modification).

#### Scenario: Days-in-stage badge on kanban card
@e2e exclude covered by pipelineAging.spec.js::labels today, one day and many days (vitest): formatAge writes Today, 1d and 12d for the card badge.
- GIVEN an item is on the pipeline board
- WHEN the card is displayed
- THEN a days indicator MUST show using the format:
  - Modified today: "Today"
  - Modified 1 day ago: "1d"
  - Modified N days ago: "Nd"

#### Scenario: Aging in list view
@e2e exclude covered in part by tests/vitest/pipelineBoardRendered.spec.js 'draws the list view with one row per item, its stage, value and age' and 'sorts the list when a column header is clicked and marks the sorted column' (vitest): each list row has an age badge in days and the column headers sort the list. Not asserted: sorting by the age column itself
- GIVEN the pipeline is in list view mode
- THEN an "Age" column MUST be present showing days since modification
- AND the column MUST be sortable

#### Scenario: Aging color coding
@e2e exclude covered by pipelineAging.spec.js 'escalates at one and two weeks' (vitest): getAgingClass returns no class below 7 days, aging-warning from 7 days and aging-alert from 14 days.
- GIVEN an item has been in stage for 7+ days
- THEN the aging indicator MUST use the `aging-warning` class (amber styling)
- AND items in stage for 14+ days MUST use the `aging-alert` class (red styling)
- AND items younger than 7 days MUST use the default neutral styling

#### Scenario: Aging color coding accessibility
@e2e exclude covered by pipelineAging.spec.js::writes the day count as text beside every colour class (vitest): every age that gets a colour class also gets its day count as text.
- GIVEN aging indicators use color to convey urgency
- THEN the indicator MUST also include text (the day count) to meet WCAG AA requirements
- AND color alone MUST NOT be the sole means of conveying aging status

---

### Requirement: Overdue Item Highlighting [V1]

Overdue items MUST be visually prominent across all views.

#### Scenario: Overdue card styling on kanban board
- GIVEN a lead's `expectedCloseDate` has passed, or a request's `occurredAt` (formerly `requestedAt`) is more than 30 days ago
- WHEN the item is displayed on the kanban board
- THEN the card MUST have a red left border (via `pipeline-card--overdue` class)
- AND the date MUST be shown in red (via `card-date--overdue` class)

#### Scenario: Overdue highlighting in list view
@e2e exclude covered in part by tests/vitest/pipelineBoardLogic.spec.js 'flags an overdue item and formats dates' (vitest): a lead past its expected close date is overdue, one without a date is not. Not asserted: the `list-row--overdue` row tint and the `overdue-date` cell colour
- GIVEN an item is overdue in list view
- THEN the row MUST have a subtle red background tint (via `list-row--overdue` class)
- AND the due date cell MUST be shown in red text (via `overdue-date` class)

#### Scenario: Overdue highlighting in My Work
- GIVEN the My Work view groups items by due status
- THEN overdue items MUST appear in the "Overdue" group at the top (sorted first)
- AND overdue items MUST have red date text
- AND the overdue count MUST be shown in the dashboard KPI widget

#### Scenario: Closed/terminal items are not overdue
@e2e exclude covered by pipelineCardActions.spec.js::calls an open lead overdue after its close date, never a settled one and pipelineCardActions.spec.js::never calls a completed, rejected or converted request overdue, and keeps new and in progress ones overdue (vitest): a lead in a won or lost stage and a request that is completed, rejected or converted compute isOverdue false; seen failing with the terminal-status check switched off.
- GIVEN a lead is in a closed pipeline stage (where `stage.isClosed === true`)
- THEN the item MUST NOT be shown as overdue regardless of dates
- AND requests with terminal status (completed, rejected, converted) MUST NOT be shown as overdue

#### Scenario: Overdue request calculation
@e2e exclude covered by pipelineCardActions.spec.js::calls a request overdue after thirty days and pipelineCardActions.spec.js::never calls a completed, rejected or converted request overdue, and keeps new and in progress ones overdue (vitest): a request older than 30 days is overdue while new or in progress, and not at 29 days or with no date.
- GIVEN a request with `occurredAt` field (formerly `requestedAt`)
- WHEN the current date is more than 30 days after `occurredAt`
- AND the request status is "new" or "in_progress"
- THEN the request MUST be flagged as overdue

---

### Requirement: Pipeline Conversion Analytics [Enterprise]

The system MUST provide stage-by-stage conversion rate metrics to identify pipeline bottlenecks.

#### Scenario: Stage conversion funnel
@e2e exclude no test asserts this yet: the funnel chart tested in tests/vitest/rapportageFunnelAndAging.spec.js 'charts the total and weighted value per stage, rounded, with a missing value as zero' (vitest) draws the value per stage; no test or code computes a conversion rate from stage to stage, the leads that entered each stage, the drop-off count or a date-range filter on the funnel
- GIVEN a pipeline with stages: Prospect -> Qualified -> Proposal -> Won
- WHEN the user views the pipeline analytics
- THEN a conversion funnel MUST display:
  - Total leads that entered each stage
  - Conversion rate from each stage to the next (e.g., Prospect -> Qualified: 65%)
  - Drop-off count at each stage
- AND the funnel MUST be filterable by date range (this month, this quarter, this year, custom)

#### Scenario: Stage average duration
@e2e exclude no test asserts this yet: tests/vitest/rapportageFunnelAndAging.spec.js 'charts the count per bucket, labelled with the bucket and its euro total when there is one' (vitest) charts open leads by age bucket; no test asserts an average number of days per stage or a highlight above 7 days
- GIVEN leads moving through pipeline stages
- WHEN the analytics view calculates stage metrics
- THEN each stage MUST show the average number of days leads spend in that stage
- AND stages where the average exceeds the aging warning threshold (7 days) MUST be highlighted

#### Scenario: Win/loss analysis
@e2e exclude covered in part by tests/vitest/indicatorsWinLossAndForecastOverride.spec.js 'sums won and lost deals into the figures' and tests/vitest/leadAnalyticsSection.spec.js 'refetches with the range the win/loss widget picks' (vitest): the widget shows the won and lost counts, the win rate, the average won value and the average days to close, for all time, 30 days, 90 days or 12 months. Not asserted: the total lost value, or a comparison of this month with last month
- GIVEN a pipeline with Won and Lost closed stages
- WHEN the analytics view is loaded
- THEN the system MUST display:
  - Total won count and value (this period)
  - Total lost count and value
  - Win rate percentage: won / (won + lost) * 100
  - Average deal size (won value / won count)
- AND the metrics MUST be comparable across time periods (this month vs last month)

#### Scenario: Bottleneck detection
@e2e exclude no test asserts this yet: no test or code flags a stage with a conversion rate below 30% or shows the "Only X% of leads progress past this stage" tooltip
- GIVEN stage conversion rates are calculated
- WHEN a stage has a conversion rate below 30%
- THEN the system SHOULD flag this stage as a potential bottleneck
- AND the stage SHOULD be visually highlighted in the funnel chart
- AND a tooltip SHOULD explain: "Only X% of leads progress past this stage"

#### Scenario: Empty pipeline analytics
- GIVEN a pipeline with no leads (or no historical data)
- WHEN the analytics view is loaded
- THEN a friendly empty state MUST be shown: "Not enough data to show analytics yet"
- AND the system MUST NOT show misleading zero-percent or NaN values

---

### Requirement: Revenue Forecasting [Enterprise]

The system MUST provide weighted revenue forecasting based on pipeline stage probabilities.

#### Scenario: Weighted pipeline value
@e2e exclude covered in part by CommercialAnalyticsServiceTest::testWeightedForecastUsesQualificationScoreNotProbability (phpunit): the weighted forecast sums value times win chance over the open leads, with the win chance capped at 100 and a lead without a score counting 0 (the stage probability is only the fallback when the caller passes it). The weighting differs from this scenario: the win chance is the qualification score, not the stage probability (decision of 2026-10-06). Not asserted: that the widget shows the unweighted total beside the weighted one
- GIVEN a pipeline where stages have probability values:
  - Prospect: 10%, Qualified: 25%, Proposal: 50%, Negotiation: 75%, Won: 100%
- WHEN the forecast widget is displayed
- THEN the weighted pipeline value MUST be calculated as:
  - Sum of (lead.value * stage.probability / 100) for all open leads
- AND the forecast MUST show both the unweighted total and the weighted (expected) total

#### Scenario: Monthly revenue projection
@e2e exclude no test asserts this yet: no test or class builds a per-month projection from `expectedCloseDate` with the number of closes, total value and weighted value, or shows closed-won revenue for past months
- GIVEN leads with `expectedCloseDate` values distributed across future months
- WHEN the forecast view is loaded
- THEN the system MUST display projected revenue per month
- AND each month MUST show: number of expected closes, total value, weighted value
- AND past months MUST show actual closed-won revenue for comparison

#### Scenario: Forecast accuracy tracking
@e2e exclude covered in part by tests/vitest/forecastAccuracy.spec.js "sets each seller's closed-won against the first week's commit" and 'fills the accuracy table from the quarter before, by seller name' (vitest): accuracy is per seller for the quarter before, closed-won against the commit of the first snapshot, and 'leaves out a seller with only one snapshot or no first-week commit' covers the seller left out. Not asserted: a trend of accuracy over several periods
- GIVEN previous months' forecasts and actual results
- WHEN the analytics view is loaded
- THEN the system SHOULD display forecast accuracy: (actual won / forecasted) * 100%
- AND trends in accuracy SHOULD be visible over time

#### Scenario: Pipeline stage probability configuration
@e2e exclude covered in part by tests/vitest/pipelineFormDialogFields.spec.js 'saves the name, probability, limit and colour of a stage' (vitest): each stage takes an optional probability, an empty one is saved as none, and a value outside 0 to 100 gets the helper text 'Probability must be between 0 and 100'. Not asserted: the 50% default for a stage without a probability, which the forecast code does not apply either (a lead with no score and no stage probability counts 0)
- GIVEN the pipeline settings sidebar
- WHEN the admin configures a pipeline's stages
- THEN each stage MUST have an optional probability field (0-100%)
- AND the probability MUST be used in weighted revenue calculations
- AND stages without a probability set MUST default to 50%

---

### Requirement: Pipeline Dashboard Widgets [Enterprise]

The system MUST provide dashboard widgets for pipeline performance metrics.

#### Scenario: Pipeline value KPI widget
- GIVEN the existing dashboard with CnStatsBlock widgets
- THEN the "Pipeline Value" widget MUST show the total unweighted value of all open leads
- AND clicking it MUST navigate to the Pipeline view

#### Scenario: Won deals trend widget
@e2e exclude covered in part by CommercialAnalyticsServiceTest::testCommercialOverviewComputesFigures (phpunit: `wonValue`, and a `previousPeriod` block in the overview) and tests/vitest/commercialTilesComparison.spec.js 'declare a good direction and the no-earlier-period text' (vitest): the Sales overview has a "Won value" tile with the count of won deals as its caption and a comparison against the period before. The tile follows the period the user picks and is not named "Won This Month". Not asserted: the up or down indicator on the page
- GIVEN the dashboard
- THEN a "Won This Month" widget SHOULD be available
- AND it MUST show the count and total value of leads moved to Won stage this month
- AND it SHOULD include a trend indicator (up/down vs previous month)

#### Scenario: Forecast widget
@e2e exclude covered in part by tests/vitest/salesOverviewBoardFigures.spec.js 'gives every KPI tile a meta line built from the overview' (vitest): the Sales overview has a "Weighted forecast" tile whose caption shows the open pipeline value and how many leads are scored. The tile follows the period the user picks, not the current quarter, and opens the lead list, not an analytics view. Not asserted: the click through
- GIVEN weighted pipeline forecasting is configured
- THEN a "Revenue Forecast" widget SHOULD be available on the dashboard
- AND it MUST show the weighted expected revenue for the current quarter
- AND clicking it MUST navigate to the pipeline analytics view

#### Scenario: Sales velocity widget
@e2e exclude no test asserts this yet: no manifest widget or service computes sales velocity (deals times average value times win rate over the cycle length) in EUR per day
- GIVEN sufficient historical data (at least 10 won deals)
- THEN a "Sales Velocity" widget SHOULD be available
- AND it MUST calculate: (number of deals * average deal value * win rate) / average sales cycle length
- AND the metric MUST be expressed as EUR/day

#### Scenario: Top performers widget
@e2e exclude no test asserts this yet: no dashboard widget ranks the top 5 users by won value
- GIVEN leads are assigned to multiple users
- THEN a "Top Performers" widget SHOULD be available showing:
  - User name
  - Won deals count and value
  - Current pipeline value
- AND the widget MUST show the top 5 users ranked by won value

---

### Requirement: Pipeline Activity Timeline [V1]

The pipeline view MUST provide access to a chronological activity feed showing all pipeline-related actions.

#### Scenario: Recent pipeline activity
@e2e exclude no test asserts this yet: no test covers a chronological pipeline activity list with timestamp, user and action description
- GIVEN the pipeline board view
- WHEN the user opens the pipeline sidebar or activity tab
- THEN a chronological list of recent pipeline activities MUST be displayed:
  - Lead created
  - Lead moved to stage X
  - Lead won/lost
  - Lead assigned to user
- AND each activity MUST show: timestamp, user, action description

#### Scenario: Stage change history for a lead
@e2e exclude no test asserts this yet: no test covers the list of stage transitions of a lead or a backward move marked as such
- GIVEN a lead has moved through stages: Prospect -> Qualified -> Proposal -> Qualified (moved back)
- WHEN the user views the lead's activity in the sidebar
- THEN all stage transitions MUST be visible in chronological order
- AND moving backwards MUST be clearly indicated

#### Scenario: Activity filtering by entity type
@e2e exclude no test asserts this yet: no test covers filtering a pipeline activity feed by lead or request
- GIVEN the pipeline shows both leads and requests
- WHEN the user views the activity feed
- THEN the user MUST be able to filter activities by entity type (lead, request, all)

---

### Requirement: Export and Reporting [Enterprise]

The system MUST support exporting pipeline data for external reporting.

#### Scenario: Export pipeline data to CSV
@e2e exclude covered in part by tests/vitest/pipelineBoardLogic.spec.js 'downloads the shown items as CSV' (vitest): the board downloads `pipeline.csv` with the items it shows, with title, stage, value, probability, assignee and expected close date. The file has no priority or age column, which this scenario lists. Not asserted: the UTF-8 byte order mark written by csvExport.js, which is in the code
- GIVEN the pipeline list view with sorted/filtered data
- WHEN the user clicks "Exporteren"
- THEN a CSV file MUST be generated containing all visible columns
- AND the file MUST include: title, stage, assignee, value, due date, priority, age
- AND the file MUST use UTF-8 encoding with BOM for Excel compatibility

#### Scenario: Export analytics report
@e2e exclude no test asserts this yet: no test covers a PDF or CSV analytics report with the funnel, win/loss, forecast summary and date range
- GIVEN the pipeline analytics view with conversion metrics
- WHEN the user clicks "Rapport exporteren"
- THEN a PDF or CSV report MUST be generated containing:
  - Conversion funnel data
  - Win/loss metrics
  - Forecast summary
  - Date range of the report

#### Scenario: Scheduled report delivery
@e2e exclude no test asserts this yet: no test covers a weekly pipeline report that is generated on a schedule and stored in Files or sent as an Activity digest
- GIVEN the admin settings
- WHEN the admin configures a weekly pipeline report
- THEN the system SHOULD generate the report automatically
- AND the report SHOULD be stored in Nextcloud Files and/or sent via Activity email digest

---

### Requirement: Pipeline Comparison [Enterprise]

The system MUST support comparing performance across multiple pipelines.

#### Scenario: Multi-pipeline overview
@e2e exclude no test asserts this yet: no test covers a summary table with leads, value, weighted forecast, win rate, average deal size and cycle time per pipeline
- GIVEN the organization has 3 pipelines: "Gemeenten", "Provincies", "Waterschappen"
- WHEN the user views the analytics overview
- THEN a summary table MUST show per pipeline:
  - Total leads, total value, weighted forecast
  - Win rate, average deal size
  - Average cycle time

#### Scenario: Pipeline switching in analytics
@e2e exclude covered in part by tests/vitest/rapportageFunnelAndAging.spec.js "reports the picked pipeline's value, and null once the pick is cleared" (vitest): the pipeline picker of the funnel chart reports the pick. Not asserted: that every analytics metric follows the pick, or that the picker matches the one on the board
- GIVEN the analytics view
- WHEN the user selects a different pipeline from the dropdown
- THEN all analytics metrics MUST update to reflect the selected pipeline
- AND the pipeline selector MUST match the one used in the kanban board view

---

### Requirement: Dashboard and pipeline aggregation — documented operations

The dashboard page render and pipeline stage aggregation implemented in this app MUST provide the operations enumerated in this change's tasks.md (for example `page`, `getSalesPipelineData`, `getServiceRequestsPipelineData`). Each listed method realises an observable part of dashboard page render and pipeline stage aggregation and MUST behave as implemented in the current codebase.

**Feature tier**: V1

#### Scenario: Documented operations are available


- GIVEN the backend service/controller is loaded
- WHEN a caller invokes one of the documented operations for dashboard page render and pipeline stage aggregation
- THEN the operation MUST execute and return a result consistent with the current implementation

---

### Requirement: Dashboard and pipeline aggregation — results derived from current CRM state

Operations for dashboard page render and pipeline stage aggregation MUST read their inputs from the relevant CRM entities/configuration and compute results from that live state (no hard-coded or stubbed responses). Derivations such as formatting, aggregation, filtering and validation MUST reflect the data present at call time.

**Feature tier**: V1

#### Scenario: Results reflect live state


- GIVEN CRM data backing dashboard page render and pipeline stage aggregation
- WHEN a documented operation runs
- THEN its output MUST be derived from that data
- AND it MUST change when the underlying data changes

---

### Requirement: Dashboard and pipeline aggregation — defensive handling of absent or invalid input

Operations for dashboard page render and pipeline stage aggregation MUST tolerate missing, empty, or malformed input without throwing unhandled errors — returning empty or default results, or surfacing a validation outcome as implemented, rather than crashing the surrounding flow.

**Feature tier**: V1

#### Scenario: Missing input does not crash the flow


- GIVEN an operation for dashboard page render and pipeline stage aggregation is called with absent or invalid input
- WHEN it executes
- THEN it MUST return a safe default or a validation result
- AND it MUST NOT raise an unhandled exception

## Current Implementation Status

**Implemented:**
- **Stage Revenue Summary:** Fully implemented in `PipelineBoard.vue`. Column headers show `getStageTotalValue()` which sums `totalsProperty` values per stage. List view includes a Value column with sorting. Uses `propertyMappings` for multi-schema support.
- **Stale Lead Detection:** Fully implemented via `pipelineUtils.js`:
  - `isStale(item, entityType)` returns true only for leads with `_dateModified` 14+ days ago.
  - Stale badge shown on kanban cards and in list view (amber "Stale" badge).
  - Only leads can be stale (requests return false).
- **Aging Indicator:** Fully implemented:
  - `getDaysAge(item)` calculates days since `_dateModified`.
  - `formatAge(days)` returns "Today", "1d", or "Xd" format.
  - `getAgingClass(days)` returns `aging-warning` (7+) or `aging-alert` (14+).
  - Shown on kanban cards and in list view "Age" column with sorting.
- **Overdue Item Highlighting:** Fully implemented:
  - Kanban: red left border via `pipeline-card--overdue`, red date via `card-date--overdue`.
  - List view: `list-row--overdue` background tint, `overdue-date` red text.
  - Dashboard: overdue items counted in KPI widget, shown in My Work with overdue items sorted first.
  - Lead overdue: `expectedCloseDate < today`.
  - Request overdue: `occurredAt` more than 30 days ago and status is new/in_progress.
- **Pipeline Value KPI:** Dashboard shows total pipeline value via `CnStatsBlock`.
- **MetricsRepository:** `lib/Service/MetricsRepository.php` provides database-level lead count, lead value, and request count queries for Prometheus metrics.

**Not yet implemented:**
- **Stale threshold configurability:** Hardcoded to 14 days in `pipelineUtils.js`.
- **Closed item overdue exclusion on kanban:** `isItemOverdue()` in `PipelineBoard.vue` does not check `stage.isClosed`.
- **Pipeline Conversion Analytics:** No funnel visualization, stage conversion rates, or win/loss analysis.
- **Revenue Forecasting:** No weighted pipeline value calculation. No stage probability fields.
- **Won deals trend widget, Sales velocity widget, Top performers widget:** Not implemented.
- **Pipeline Activity Timeline in sidebar:** Activity events exist but no timeline UI in pipeline view.
- **Export and Reporting:** No CSV/PDF export from pipeline views.
- **Pipeline Comparison:** No multi-pipeline analytics overview.

**Partial implementations:**
- Aging uses `_dateModified` as proxy for stage duration (matches spec but may not reflect true stage entry date).
- Dashboard has basic KPI widgets (open leads, open requests, pipeline value, overdue count) but no trend/analytics widgets.

### Standards & References
- WCAG AA: Color coding supplemented with text labels (badge text, day counts).
- CRM analytics patterns from EspoCRM (funnel, win/loss, forecast).
- Prometheus metrics endpoint at `lib/Controller/MetricsController.php` for operational monitoring.

### Specificity Assessment
- V1 requirements (visual indicators) are well-implemented and specific.
- Enterprise requirements (analytics, forecasting) need new components and possibly backend analytics endpoints.
- **Resolved:** Stale threshold should be configurable (new scenario added).
- **Resolved:** Closed items should be excluded from overdue on kanban (gap identified).
- **Open question:** Should aging track actual stage entry date (requires new field) or continue using `_dateModified`?
- **Open question:** Should conversion analytics use OpenRegister audit logs or a separate events table for historical tracking?
