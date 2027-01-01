# declarative-view-system Specification

## Purpose
Pipelinq renders its list, detail and reporting pages from declarative manifest pages (`type:"index"`, `type:"detail"`, `type:"dashboard"`) instead of custom Vue views. A page that needs a primitive the manifest does not offer yet stays custom, with the reason recorded in the manifest.

## Requirements

### Requirement: Convertible list pages MUST render from a declarative type:index manifest page

The system MUST render the PosTransactions, PosRefunds, Blasts, ZReports and
Bookings list surfaces from declarative `type:"index"` manifest pages rather
than host-app `type:"custom"` views. Each such page MUST drive its columns,
status-badge colours, date formatting and row navigation from manifest
`config` (declarative column renderers + `actions`/`headerActions` with
`handler:"navigate"`), and MUST NOT depend on a host-app list `.vue` component
or its `registry` `kind:page` entry.

#### Scenario: ZReports renders as a declarative index

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to the Boekhoudkundige-Afhandeling route `/pos/z-reports`
- THEN the page MUST render a table of `posZReport` objects with the reference,
  date, terminal, transaction-count, total, status and created columns
- AND the status column MUST render as a coloured badge
- AND clicking a row's open action MUST navigate to the existing `ZReportDetail`
  route for that object
- AND no `ZReportList.vue` host component MUST be required to render the page

#### Scenario: Bookings renders as a view-only declarative index

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to the Bookings route `/bookings`
- THEN the page MUST render a table of `booking` objects with a formatted
  date/time column and a coloured status badge
- AND no Add / create control MUST be shown (bookings are created via the
  public portal flow)
- AND clicking a row's open action MUST navigate to the existing `BookingDetail`
  route for that object

### Requirement: Pages needing an unavailable declarative primitive MUST stay custom with a recorded reason

The system MUST keep the Resources, Services, Projects, BillingCategories and
Analytics surfaces as `type:"custom"` manifest pages until the nc-vue
primitive each requires exists, and the manifest entry for each MUST record the
reason and the missing primitive in its `_note`. Functionality MUST NOT be
silently dropped to force a conversion.

#### Scenario: A page with a non-expressible renderer is not half-converted

- GIVEN a list page whose cells need a currency / colour-swatch renderer, a
  bespoke client-side sort, or a create-to-detail action that the declarative
  `navigate` handler cannot express
- WHEN the round-1 conversion is applied
- THEN that page MUST remain `type:"custom"` with its host component intact
- AND its manifest `_note` MUST state which nc-vue primitive is missing
- AND its existing behaviour (formatting, sort, create entry point) MUST be
  preserved unchanged

### Requirement: Services, Resources and Projects MUST render from declarative type:index pages with create-to-detail actions

The system MUST render the Services, Resources and Projects list surfaces from
declarative `type:"index"` manifest pages rather than host-app `type:"custom"`
views. Each MUST drive its columns, value formatting and row navigation from
manifest `config`, MUST expose a "New" header action that navigates to the
matching detail route in create mode via a literal `params:{ id:"new" }`, and
MUST NOT depend on a host-app list `.vue` component or its `registry`
`kind:page` entry. The Services page MUST format `price` as EUR currency and
`durationMinutes` as a duration.

#### Scenario: Services renders as a declarative index with currency and duration

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to the Services route `/services`
- THEN the page MUST render a table of `service` objects including a `price`
  column formatted as EUR currency and a `durationMinutes` column formatted as
  a duration
- AND a "New service" header action MUST navigate to the `ServiceDetail` route
  with `id:"new"` (the create form)
- AND clicking a row MUST navigate to the `ServiceDetail` route for that object
- AND no `ServiceList.vue` host component MUST be required to render the page

#### Scenario: Resources New action opens the create form

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to the Resources route `/resources`
- THEN the page MUST render a table of `resource` objects
- AND a "New resource" header action MUST navigate to the `ResourceDetail`
  route with `id:"new"`

#### Scenario: Projects renders as a declarative index

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to the Projects route `/projects`
- THEN the page MUST render a table of `project` objects including a
  `budgetAmount` column formatted as EUR currency and a billable indicator
- AND a "New project" header action MUST navigate to the `ProjectDetail` route
  with `id:"new"`

### Requirement: BillingCategories MUST render from a declarative type:index page with a colour swatch and default sort

The system MUST render the BillingCategories list surface from a declarative
`type:"index"` manifest page. The `name` column MUST render a colour swatch
read from the row's `color` field, a DBA badge column MUST be shown, and the
page MUST apply a declarative default multi-key sort by `type` then `name`.

#### Scenario: BillingCategories renders with swatch and type-then-name sort

@e2e exclude the `/billing-categories` page no longer exists to render — `src/menu-layout.json#_removalsNote` records that nav-ia-cleanup dropped the "Reports & Compliance" group "and its sole child 'Billing categories' … only the nav entry and its three pages go", and `src/manifest.json` accordingly declares no BillingCategories page. The surviving `billingCategory` surface is the "Hours by billing category" widget on the Operational dashboard, asserted end-to-end by `tests/e2e/spec-coverage/billing-categories.spec.ts`.

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to the BillingCategories route `/billing-categories`
- THEN the page MUST render a table of `billingCategory` objects whose `name`
  column shows a colour swatch from the `color` field
- AND a DBA badge column MUST be present
- AND rows MUST default-sort by `type` ascending then `name` ascending
- AND no `BillingCategoryList.vue` host component MUST be required

### Requirement: The Client 360 detail MUST render from a declarative type:detail page with in-body sections

The system MUST render the Client 360 surface from a declarative `type:"detail"`
manifest page rather than a host-app `type:"custom"` view. The page MUST render
the client's identity and account fields in the body via the default object data
widget, MUST surface cross-schema KPI chips via `summaryAggregates`, MUST render
the related contacts / leads / requests / projecten / contactmomenten /
complaints lists via `relatedCollections` (foreign key `client`) with row
navigation to each detail route, and MUST host the Relationships, Activity,
Communication History, Bookings and contactmoment quick-log sub-features IN THE
PAGE BODY via `bodyWidgets` (registered host components of `kind:"section"`).
The page MUST NOT depend on a `ClientDetail.vue` host component or a
`registry` `kind:page` entry.

#### Scenario: Client 360 renders chips, related lists and in-body sections

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to a client detail route `/clients/{id}`
- THEN the page MUST render the client's identity and account fields in the body
- AND `summaryAggregates` header chips MUST show open-lead count and value,
  won-lead count and value, and a new-requests count scoped to the client
- AND `relatedCollections` sections MUST render the client's contacts, leads,
  requests, projecten, contactmomenten and complaints
- AND clicking a related row MUST navigate to that object's detail route
- AND the Relationships, Activity, Communication History, Bookings and
  contactmoment quick-log sub-features MUST render as titled sections in the page
  body (NOT the sidebar), each reading the current client object's context
- AND no `ClientDetail.vue` host component MUST be required to render the page

### Requirement: The Contact detail MUST render from a declarative type:detail page with a relation-link and in-body sections

The system MUST render the Contact surface from a declarative `type:"detail"`
manifest page rather than a host-app `type:"custom"` view. The page MUST render
the contact's role / email / phone / client fields in the body via the default
object data widget, MUST expose a parent-organisation relation-link action via
`relationLinks` (foreign key `client`) that patches the linked client, and MUST
host the BSN/BRP panel, Relationships and Communication History sub-features IN
THE PAGE BODY via `bodyWidgets` (registered host components of `kind:"section"`).
The page MUST NOT depend on a `ContactDetail.vue` host component or a `registry`
`kind:page` entry.

#### Scenario: Contact renders its fields and its panels

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to a contact detail route `/contacts/{id}`
- THEN the page MUST render the contact's name / client / email / phone fields
  in the contact details of the Overview tab, the client shown by its name
- AND the BSN/BRP panel, Relationships, Channels and Messages MUST render as
  tabs of the page's tab strip (board PqContactPerson), each reading the
  current contact object's context; the board draws no separate
  "Link to Organisation" action, the client is changed through Edit
- AND no `ContactDetail.vue` host component MUST be required to render the page

### Requirement: Detail sub-features kept-with-reason MUST be recorded in the manifest

The system MUST record, in the manifest page `_note`, any feature of the former
host views that has no declarative primitive, rather than silently dropping it.
Specifically: the "Edit in Contacts" deep-link and the
delete-with-linked-entity warning have no declarative primitive; the
`summaryAggregates` equality-only filters express "Open leads" as `status:open`
and a single "New requests" chip; and the contactmoment quick-log / BRP panel no
longer auto-refresh on save (the page Refresh action re-runs the sections).

#### Scenario: Kept-with-reason items are documented

- GIVEN the declarative ClientDetail and ContactDetail manifest pages
- WHEN a reviewer reads the page `_note`
- THEN the note MUST state which former-view behaviours were kept-as-note and
  why (no declarative primitive / equality-only aggregation / no host re-fetch)

### Requirement: Reporting dashboards MUST render from declarative type:dashboard pages with endpoint stat widgets and a period filter

The system MUST render the Contact reporting, Channel analytics, Agent
performance, Lead analytics, SLA attainment and MDM data-quality surfaces from
declarative `type:"dashboard"` manifest pages rather than host-app
`type:"custom"` views. A dashboard's headline KPIs MUST be `stat` widgets whose
`source` is `{ kind:"endpoint", url, path, params }` reading an app REST
endpoint at a JSON dot-path, and a `pageFilters` period select MUST drive the
query via a `@page.period` token. Each bespoke chart/table that the stat grid
cannot express MUST be hosted in-body via `config.bodyWidgets` referencing a
registered host component of `kind:"section"` (reading the page filters via
`@workspace.*`). A converted page MUST NOT depend on its former host `.vue`
component or a `registry` `kind:"page"` entry.

#### Scenario: Contact reporting KPIs populate from the endpoint and re-query on period change

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to the Contact reporting route `/rapportage/contactmomenten`
- THEN the page MUST render four KPI tiles (Total Contacts, FCR %, Avg Handling
  Time, SLA Compliance) populated from `GET /api/rapportage/kpis` at the dot-paths
  `total` / `fcrRate` / `avgHandlingTime` / `slaCompliance`
- AND a per-channel distribution chart with a CSV export MUST render in the body
  from the `ChannelDistributionSection` host component
- AND selecting a different period MUST re-query the endpoint with the new
  `period` and update every KPI and the channel section
- AND no `RapportageDashboard.vue` host component MUST be required

#### Scenario: Channel analytics renders a comparison table driven by period and granularity

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to the Channel analytics route `/rapportage/channels`
- THEN the page MUST expose a period and a granularity `pageFilter`
- AND a per-channel comparison table (total / FCR / SLA, colour-keyed) MUST
  render in the body from the `ChannelComparisonSection` host component, reading
  both filters via `@workspace.period` and `@workspace.granularity`
- AND no `ChannelAnalytics.vue` host component MUST be required

#### Scenario: Agent performance renders a leaderboard driven by period

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to the Agent performance route `/rapportage/agents`
- THEN a sortable per-agent leaderboard plus a team-summary footer MUST render
  in the body from the `AgentPerformanceSection` host component, reading
  `@workspace.period`
- AND no `AgentPerformance.vue` host component MUST be required

#### Scenario: Lead analytics renders the four lead widgets from one fetch

- GIVEN the user opens the Pipelinq app
- WHEN they navigate to the Lead analytics route `/rapportage`
- THEN the pipeline-funnel bar chart, source-performance table, lead-aging donut
  and win/loss pie MUST render in the body from one `LeadAnalyticsSection` host
  component fed by a single render of the report engine's `lead-pipeline`
  template (`POST /apps/openregister/api/reports/generate`, format json)
- AND the win/loss date-range selector MUST render the section again over the
  chosen period
- AND no `RapportageView.vue` host component MUST be required

### Requirement: A relative period token MUST be resolved to a date window server-side

The system MUST resolve a relative `period` request parameter (`today` /
`week` / `month`) into a `from`/`to` window inside `ReportingController` so a
declarative dashboard can drive every KPI with a single static `period` select
and no client-side date math. An explicit `from`/`to` pair MUST take precedence
over `period`.

#### Scenario: period token resolves to a from/to window

- GIVEN a reporting endpoint call with `period=month` and no `from`/`to`
- WHEN `ReportingController` handles the request
- THEN it MUST query the window `[first-of-month, today]`
- AND a call with `period=week` MUST query `[Monday-of-this-week, today]`
- AND a call with an explicit `from`/`to` MUST use that pair unchanged

### Requirement: Reporting surfaces needing an unavailable declarative primitive MUST stay custom with a recorded reason

The system MUST keep the Pipeline analytics, Forecast (and Forecast trend),
Loyalty reporting and Blast performance surfaces as host-app `type:"custom"`
pages until the declarative dashboard primitive each needs exists, and MUST
record a precise `_note` on the page definition naming the missing primitive.

#### Scenario: kept-custom reporting pages carry a recorded reason

- GIVEN the Pipelinq manifest
- WHEN the Pipeline analytics, Forecast, Loyalty reporting and Blast performance
  pages are inspected
- THEN each MUST remain `type:"custom"`
- AND each MUST carry a `_note` naming the missing declarative primitive
  (e.g. derived/ratio stat source, OR-collection pageFilter options, a
  current-period token, a tab-container body primitive, or a client-side
  statistical widget source)

### Requirement: Persisted overrides are only requested from an installed buildiq (REQ-DVS-OVERRIDE-PROBE)
At boot pipelinq MUST ask buildiq for persisted manifest overrides only when
buildiq (or its old app id openbuild) is enabled for the current user. Without
it, pipelinq MUST use the bundled manifest and MUST NOT send the request.

#### Scenario: buildiq is not installed
@e2e exclude covered by tests/vitest/persistedOverrides.spec.js 'makes no request when buildiq is not installed' (vitest): with neither buildiq nor openbuild enabled loadPersistedOverrides makes no request to /apps/buildiq/api/app-overrides/pipelinq and returns the bundled manifest unchanged
- **GIVEN** an instance where buildiq and openbuild are not enabled
- **WHEN** a user opens any pipelinq page
- **THEN** no request MUST go to `/apps/buildiq/api/app-overrides/pipelinq`
- **AND** the page MUST render from the bundled manifest

#### Scenario: buildiq is installed
- **GIVEN** an instance where buildiq is enabled and holds an override for pipelinq
- **WHEN** a user opens any pipelinq page
- **THEN** pipelinq MUST request `/apps/buildiq/api/app-overrides/pipelinq` once
- **AND** MUST apply the returned delta over the bundled manifest
@e2e exclude covered by tests/vitest/persistedOverrides.spec.js 'asks buildiq and applies the delta when buildiq is installed' (vitest): with buildiq enabled pipelinq calls GET /apps/buildiq/api/app-overrides/pipelinq once and the returned delta retitles the clients page over the bundled manifest, keeping its route

### Requirement: A list shows its board's page size

An index page whose board draws a page of rows SHALL set that page size with
`pagination.limit`: 5 for Campaigns and Contacts, 8 for Bookings and Clients.
The Templates list SHALL sort by name. Every cash shift row SHALL carry a row
actions button whose View action opens the shift. The organisations list
SHALL show the columns the dossiq organisations list shows: Name, KvK
number, Legal form, Place, Open cases, Open tickets and Last contact.

#### Scenario: Campaigns show five a page
@e2e exclude covered by tests/vitest/listPageSizes.spec.js 'Campaigns shows the board page size' (vitest): the Campaigns page declares pagination limit 5 and the simple menu layout does not override it, so six campaigns show five rows and the pager offers a second page; the rendered pager itself is the table component's

- **GIVEN** the Zuiddrecht set with six campaigns
- **WHEN** a user opens Campaigns
- **THEN** the table shows 5 rows and the pager offers a second page

#### Scenario: A cash shift row has its actions button
@e2e exclude covered by tests/vitest/listPageSizes.spec.js 'gives every cash shift a row actions button that opens it' (vitest): the CashShifts list declares one row action View that navigates to CashShiftDetail

- **GIVEN** the cash drawer list
- **WHEN** a user opens it
- **THEN** every row ends with an actions button whose View opens the shift
