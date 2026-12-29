---
status: done
---

# Prometheus Metrics Endpoint

## Purpose

@e2e exclude backend API endpoint — Prometheus metrics and health check are HTTP API concerns; no UI surface; covered by Newman

Expose application metrics in Prometheus text exposition format at `GET /api/metrics` for monitoring, alerting, and operational dashboards. Provide a complementary health check endpoint for container orchestration. Enable CRM-specific observability covering pipeline value, client counts, conversion rates, and OpenRegister integration health.

## Requirements

### Requirement: Prometheus Metrics Endpoint
The system SHALL expose a dedicated metrics endpoint that returns all application metrics in Prometheus text exposition format (version 0.0.4). The endpoint MUST be served at `GET /index.php/apps/pipelinq/api/metrics` and MUST return the `Content-Type: text/plain; version=0.0.4; charset=utf-8` header. The existing `MetricsController` (`lib/Controller/MetricsController.php`) implements this endpoint with gauge metrics; this requirement formalizes the contract and extends it with authentication options for external scrapers.

#### Scenario: Prometheus scrapes metrics endpoint
- **GIVEN** Prometheus is configured to scrape `/index.php/apps/pipelinq/api/metrics` every 15 seconds
- **WHEN** Prometheus sends a GET request to the metrics endpoint
- **THEN** the response MUST return HTTP 200 with `Content-Type: text/plain; version=0.0.4; charset=utf-8`
- **AND** the response body MUST contain valid Prometheus exposition format with `# HELP`, `# TYPE`, and metric lines

@e2e exclude covered by MetricsControllerTest::testMetricsAreRendered (phpunit): GET answers 200 with Content-Type 'text/plain; version=0.0.4; charset=utf-8' and serves the observability engine's exposition text (# HELP, # TYPE and metric lines) unchanged

#### Scenario: Metrics endpoint requires admin authentication by default
- **GIVEN** a non-admin user or unauthenticated client requests the metrics endpoint
- **WHEN** the request is processed by the Nextcloud controller framework
- **THEN** the response MUST return HTTP 401 or HTTP 403
- **AND** no metric data SHALL be exposed to unauthorized users

@e2e exclude covered by MetricsControllerTest::testOnlyAdminsMayScrape (phpunit): metrics#index is routed at GET /api/metrics and carries neither PublicPage nor NoAdminRequired (attribute or annotation), so Nextcloud's framework answers 401/403 to anyone but an admin before any metric is rendered

#### Scenario: Metrics endpoint supports token-based authentication for scrapers
- **GIVEN** an admin has configured a metrics API token in app settings (`metrics_api_token`)
- **WHEN** a request includes the header `Authorization: Bearer <token>`
- **THEN** the metrics endpoint MUST return metrics without requiring a Nextcloud session
- **AND** requests with invalid tokens MUST receive HTTP 403

@e2e exclude not built: the endpoint is admin-only and no `metrics_api_token` setting exists

#### Scenario: Metrics response completes within SLA
- **GIVEN** the Pipelinq database contains up to 100,000 CRM objects across all schemas
- **WHEN** the metrics endpoint is scraped
- **THEN** the full response MUST be generated within 2 seconds
- **AND** the counting MUST be done by OpenRegister's observability engine, not by a query of Pipelinq's own

@e2e exclude moved to OpenRegister's observability spec: the response time is the engine's counting, not Pipelinq code, and no Pipelinq query exists any more (its own queries are gone)

@e2e exclude not unit-testable: the 2 second budget over 100,000 objects needs a loaded stack, and the counting is done by OpenRegister's metrics engine, not by a MetricsRepository in this app (none exists, spec drift); MetricsControllerTest::testMetricsAreRendered only shows the controller serves the engine's text without extra work

### Requirement: CRM Entity Count Metrics
The system MUST expose gauge metrics for all core CRM entities: clients, contacts, leads, and service requests. The gauges are declared in `src/manifest.json` under `observability.metrics`; `MetricsController` hands that manifest to OpenRegister's observability engine (`MetricsEngine`), which counts the objects and renders the text. This requirement fixes the metric names, labels and sources Pipelinq declares; the numbers the engine renders are OpenRegister's concern.

#### Scenario: Client and contact totals
@e2e exclude covered by observabilityMetricsDeclared.spec.js::counts clients and contacts by their own schema, as gauges (vitest): clients_total and contacts_total are declared as gauges counting the client and contact schemas of the pipelinq register, so the endpoint prints their TYPE gauge lines and the totals; the counting itself is OpenRegister's AppHost engine, tested in openregister.

- **GIVEN** the Pipelinq register contains 250 clients and 430 contacts
- **WHEN** the metrics endpoint is scraped
- **THEN** `pipelinq_clients_total 250` and `pipelinq_contacts_total 430` MUST be present
- **AND** both metrics MUST have `# TYPE pipelinq_clients_total gauge` and `# TYPE pipelinq_contacts_total gauge` annotations

@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testClientAndContactTotalsAreGaugesOverTheirSchemas (phpunit): the manifest declares `clients_total` and `contacts_total` as gauges counting the client and contact schemas of the pipelinq register; the count the engine renders is proven in OpenRegister's observability spec

#### Scenario: Lead counts by status and pipeline
@e2e exclude covered by observabilityMetricsDeclared.spec.js::counts leads by status and pipeline (vitest): leads_total is declared as an object count of the lead schema grouped by status and pipeline, which gives the labelled series; the counting itself is the engine's.

- **GIVEN** the system contains 40 leads in status "new" in pipeline "sales" and 15 leads in status "won" in pipeline "sales"
- **WHEN** the metrics endpoint is scraped
- **THEN** the response MUST include:
  - `pipelinq_leads_total{status="new",pipeline="sales"} 40`
  - `pipelinq_leads_total{status="won",pipeline="sales"} 15`

@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testLeadsAreCountedByStatusAndPipeline (phpunit): the manifest declares `leads_total` as a gauge counting leads grouped by status and pipeline; the label rendering is the engine's

#### Scenario: Service request counts by status
@e2e exclude covered by observabilityMetricsDeclared.spec.js::counts service requests as tickets of type request, by status (vitest): service_requests_total is declared as a count of tickets of type request grouped by status; seen failing with the filter turned to complaint; the counting itself is the engine's.

- **GIVEN** the system contains 80 requests in status "open" and 120 in status "closed"
- **WHEN** the metrics endpoint is scraped
- **THEN** the response MUST include:
  - `pipelinq_service_requests_total{status="open"} 80`
  - `pipelinq_service_requests_total{status="closed"} 120`

@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testServiceRequestsAreRequestTicketsCountedByStatus (phpunit): the manifest declares `service_requests_total` over the tickets of type request, grouped by status; the label rendering is the engine's

#### Scenario: Entity counts update after CRUD operations
- **GIVEN** `pipelinq_clients_total` is 250
- **WHEN** 5 new clients are created via the OpenRegister API and the metrics endpoint is scraped
- **THEN** `pipelinq_clients_total` MUST report 255

@e2e exclude moved to OpenRegister's observability spec: the gauge is counted live by OpenRegister's engine on every scrape, so a count that follows creates is the engine's behaviour; Pipelinq declares the source and holds no count of its own

### Requirement: Pipeline Value Metrics
The system MUST expose gauge metrics for aggregate pipeline value in EUR, broken down by pipeline name. The `leads_value_total` gauge sums the `value` of the lead schema per pipeline (source kind `objectSum`); this requirement fixes that declaration and the financial precision of what is rendered.

#### Scenario: Pipeline value by pipeline name
@e2e exclude covered by observabilityMetricsDeclared.spec.js::sums the lead value by pipeline over every status, with no status filter (vitest): leads_value_total is declared as a sum of the lead value grouped by pipeline, which gives one series per pipeline name; the summing itself is OpenRegister's AppHost engine.

- **GIVEN** pipeline "enterprise" has a total lead value of EUR 150,000.50 and pipeline "smb" has EUR 42,300.00
- **WHEN** the metrics endpoint is scraped
- **THEN** the response MUST include:
  - `pipelinq_leads_value_total{pipeline="enterprise"} 150000.5`
  - `pipelinq_leads_value_total{pipeline="smb"} 42300`

@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testPipelineValueSumsEveryLeadPerPipeline (phpunit): the manifest declares `leads_value_total` as the sum of the lead `value` per pipeline; the number format (150000.5, 42300) is the engine's and belongs to OpenRegister's observability spec

#### Scenario: Pipeline value excludes lost leads
@e2e exclude covered by observabilityMetricsDeclared.spec.js::sums the lead value by pipeline over every status, with no status filter (vitest): the sum declares no status filter, so won and lost leads both count and the status split stays with leads_total; seen failing with a won-only filter added.

- **GIVEN** pipeline "sales" has leads valued at EUR 100,000 in status "won" and EUR 30,000 in status "lost"
- **WHEN** the metrics endpoint is scraped
- **THEN** `pipelinq_leads_value_total{pipeline="sales"}` MUST include all leads regardless of status (the full pipeline is tracked)
- **AND** status-specific filtering SHOULD be achievable by querying `pipelinq_leads_total` labels

@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testPipelineValueSumsEveryLeadPerPipeline (phpunit): the declared sum has no filter, so won and lost leads both count; `leads_total` carries the status label for filtering

### Requirement: Lead Conversion Rate Metrics
The system MUST expose a gauge metric representing the lead conversion rate per pipeline, calculated as the ratio of won leads to total leads (excluding leads still in progress). This metric enables sales performance monitoring and forecasting.

#### Scenario: Conversion rate calculation
- **GIVEN** pipeline "sales" has 60 total leads, of which 15 are "won" and 10 are "lost" (35 still active)
- **WHEN** the metrics endpoint is scraped
- **THEN** `pipelinq_conversion_rate{pipeline="sales"}` MUST report `0.6` (15 won / 25 resolved)
- **AND** if no leads have been resolved, the metric MUST report `0`

@e2e exclude not built: the manifest declares no conversion-rate gauge, so there is nothing to test yet

#### Scenario: Conversion rate with empty pipeline
- **GIVEN** pipeline "new-vertical" has 0 leads
- **WHEN** the metrics endpoint is scraped
- **THEN** `pipelinq_conversion_rate{pipeline="new-vertical"}` MUST report `0` (not NaN or absent)

@e2e exclude not built: the manifest declares no conversion-rate gauge, so there is nothing to test yet

### Requirement: API Latency and Request Tracking
The system MUST track HTTP request counts and response time distribution for all Pipelinq API endpoints. Since Pipelinq is a thin client that delegates CRUD to OpenRegister, these metrics focus on the Pipelinq-specific endpoints (settings, configuration, metrics, health). None of this is built yet: the manifest declares no request counter, histogram or error counter.

#### Scenario: HTTP request counter with labels
- **GIVEN** 200 GET requests to `/api/metrics` returned HTTP 200 and 5 GET requests to `/api/health` returned HTTP 200
- **WHEN** the metrics endpoint is scraped
- **THEN** the response MUST include:
  - `pipelinq_requests_total{method="GET",endpoint="/api/metrics",status="200"} 200`
  - `pipelinq_requests_total{method="GET",endpoint="/api/health",status="200"} 5`

@e2e exclude not built: no request counter is declared or collected

#### Scenario: Request duration histogram with standard buckets
- **GIVEN** API requests have been processed with varying latencies
- **WHEN** the metrics endpoint is scraped
- **THEN** `pipelinq_request_duration_seconds` histogram MUST be present with bucket boundaries at 0.01, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0, 10.0 seconds
- **AND** each bucket MUST carry `method` and `endpoint` labels

@e2e exclude not built: no histogram is declared or collected

#### Scenario: Error counter by type
- **GIVEN** 3 database errors and 2 validation errors have occurred during Pipelinq operations
- **WHEN** the metrics endpoint is scraped
- **THEN** `pipelinq_errors_total{type="database"} 3` and `pipelinq_errors_total{type="validation"} 2`

@e2e exclude not built: no error counter is declared or collected

### Requirement: Health Check Endpoint
The system MUST expose a JSON health check endpoint at `GET /index.php/apps/pipelinq/api/health` that reports the status of all critical subsystems. `HealthController` (`lib/Controller/HealthController.php`) hands the manifest's `observability.health.checks` (the database, and the filesystem as a degraded-only check) to OpenRegister's `HealthCheckExecutor` and answers with its status; without the engine it answers `degraded` with `checks.openregister` set to `unavailable`.

#### Scenario: All checks pass
- **GIVEN** the database is accessible and the filesystem is writable
- **WHEN** `GET /api/health` is requested
- **THEN** HTTP 200 with `{"status": "ok", "version": "1.2.0", "checks": {"database": "ok", "filesystem": "ok"}}`

@e2e exclude covered by tests/Unit/Controller/HealthControllerTest.php::testReportsTheEngineResult (phpunit): a healthy engine result answers HTTP 200 with status ok, the app, its version and every check as the engine reported it; the manifest names the database and filesystem checks (ObservabilityManifestTest::testHealthChecksTheDatabaseAndTheFilesystemAsDegraded)

#### Scenario: Database failure produces error status
@e2e exclude covered by observabilityMetricsDeclared.spec.js::declares a database check that fails the probe and a filesystem check that only degrades it and HealthControllerTest::testAFailingCheckWithCors (vitest, phpunit): the database check is declared with the default severity, so its failure makes the status error, and the controller test shows a failing check keeping the engine's 503; the connection test itself is the engine's.

- **GIVEN** the database connection has been lost
- **WHEN** `GET /api/health` is requested
- **THEN** HTTP 503 with `{"status": "error", "checks": {"database": "failed: Connection refused", "filesystem": "ok"}}`
- **AND** `pipelinq_up` gauge MUST be set to 0 on the next metrics scrape

@e2e exclude covered by tests/Unit/Controller/HealthControllerTest.php::testADatabaseFailureIsAnError and ::testAFailingCheckWithCors (phpunit): an error result answers HTTP 503 with status error and the database check reading the failure reason, also with CORS headers; the failed-text wording is the executor's, and the `pipelinq_up` gauge is the engine's, not declared in the manifest

#### Scenario: Filesystem failure produces degraded status
@e2e exclude covered by observabilityMetricsDeclared.spec.js::declares a database check that fails the probe and a filesystem check that only degrades it (vitest): the filesystem check is declared with severity degraded, so its failure keeps HTTP 200 with status degraded; seen failing with the severity removed.

- **GIVEN** the temp directory is not writable but the database is healthy
- **WHEN** `GET /api/health` is requested
- **THEN** HTTP 200 with `{"status": "degraded", "checks": {"database": "ok", "filesystem": "failed: cannot write to temp directory"}}`

@e2e exclude covered by tests/Unit/Controller/HealthControllerTest.php::testAFilesystemFailureIsDegradedButStillAnswers and ObservabilityManifestTest::testHealthChecksTheDatabaseAndTheFilesystemAsDegraded (phpunit): a degraded result answers HTTP 200 with status degraded and the filesystem check reading the failure reason, and the manifest declares the filesystem check with severity degraded, so its failure never errors; the executor that reads the severity is OpenRegister's

#### Scenario: Health check is usable by container orchestrators
- **GIVEN** a Kubernetes or Docker deployment with liveness probes configured
- **WHEN** the orchestrator sends `GET /api/health` at regular intervals
- **THEN** HTTP 200 indicates the container is healthy; HTTP 503 triggers a restart

@e2e exclude covered by HealthControllerTest::testReportsTheEngineResult and ::testAFailingCheckWithCors (phpunit): a healthy result answers HTTP 200, a failing check keeps the engine's HTTP 503

### Requirement: OpenRegister Integration Health
The system MUST verify connectivity to the OpenRegister app, which is the data layer for all Pipelinq entities. Since Pipelinq owns no database tables and delegates all CRUD to OpenRegister, a failure in OpenRegister renders Pipelinq non-functional. Today the health answer reports OpenRegister only as `unavailable` when its observability engine cannot be resolved.

#### Scenario: OpenRegister app is installed and enabled
- **GIVEN** the OpenRegister app is installed and enabled in Nextcloud
- **WHEN** the health endpoint checks dependencies
- **THEN** `checks.openregister` MUST report `"ok"`
- **AND** `pipelinq_dependency_up{dependency="openregister"} 1`

@e2e exclude not built: the health answer has no `openregister` check when the engine runs, and `pipelinq_dependency_up` is not declared

#### Scenario: OpenRegister app is disabled
- **GIVEN** the OpenRegister app has been disabled by an admin
- **WHEN** the health endpoint checks dependencies
- **THEN** `checks.openregister` MUST report `"unavailable: app disabled"`
- **AND** `pipelinq_dependency_up{dependency="openregister"} 0`
- **AND** the overall status MUST be `"error"` (Pipelinq cannot function without OpenRegister)

@e2e exclude covered in part by tests/Unit/Controller/HealthControllerTest.php::testDegradesWithoutTheEngine (phpunit): without OpenRegister's engine the answer is HTTP 200 with status degraded and `checks.openregister` unavailable; the "unavailable: app disabled" text, the error status and `pipelinq_dependency_up` are not built

#### Scenario: OpenRegister register not configured
- **GIVEN** OpenRegister is enabled but the Pipelinq register has not been imported via `ConfigurationService`
- **WHEN** the health endpoint checks the register configuration
- **THEN** `checks.register_configured` MUST report `"missing"` and overall status MUST be `"degraded"`

@e2e exclude not built: no `register_configured` check exists

### Requirement: Standard Application Info Metrics
Every Pipelinq deployment MUST expose a baseline set of info and health gauge metrics consistent with the shared Conduction app pattern (OpenRegister, OpenCatalogi, Procest).

#### Scenario: Application info gauge
- **GIVEN** Pipelinq version 1.2.0 is running on PHP 8.2.15
- **WHEN** the metrics endpoint is scraped
- **THEN** the response MUST include:
  - `pipelinq_info{version="1.2.0",php_version="8.2.15"} 1`

@e2e exclude not built in Pipelinq: no `pipelinq_info` gauge is declared in the manifest; whether the engine adds an info line of its own is OpenRegister's observability spec

#### Scenario: Application health gauge reflects health endpoint
- **GIVEN** the health endpoint reports status "degraded"
- **WHEN** the metrics endpoint is scraped
- **THEN** `pipelinq_up` MUST be `0`
- **AND** operators can correlate with `GET /api/health` for details

@e2e exclude not built in Pipelinq: no `pipelinq_up` gauge is declared in the manifest

### Requirement: Metrics Export Format Compliance
All metrics MUST strictly comply with the Prometheus text exposition format and the OpenMetrics specification. The text is rendered by OpenRegister's observability engine (`MetricsEngine::render`), not by Pipelinq code; the edge cases below are that engine's contract and are proven in OpenRegister's observability spec. Pipelinq's part is to pass the engine's output through unchanged with the Prometheus content type.

#### Scenario: Label values are properly escaped
- **GIVEN** a pipeline name contains special characters like `"enterprise \"premium\""` or newlines
- **WHEN** the metrics endpoint renders this label
- **THEN** the label MUST be escaped per Prometheus spec: backslashes doubled, quotes escaped, newlines as `\n`
- **AND** OpenRegister's `MetricsEngine` MUST handle all three escape cases

@e2e exclude moved to OpenRegister's observability spec: label escaping is done by `MetricsEngine`, which Pipelinq calls unchanged (MetricsControllerTest::testMetricsAreRendered shows the engine's text served as it is)

@e2e exclude spec drift: no MetricsFormatter or sanitizeLabel exists in the app; the exposition text and its escaping are produced by OpenRegister's metrics engine and tested there, and MetricsControllerTest::testMetricsAreRendered shows the controller serves that text unchanged

#### Scenario: Empty result sets produce valid output
- **GIVEN** there are no leads in the system (empty CRM)
- **WHEN** the metrics endpoint is scraped
- **THEN** `pipelinq_leads_total` MUST still be present with a `# HELP` and `# TYPE` line but no data lines
- **AND** `pipelinq_clients_total 0` and `pipelinq_contacts_total 0` MUST be present

@e2e exclude moved to OpenRegister's observability spec: the engine decides what an empty source renders

#### Scenario: Metrics output ends with newline
- **GIVEN** OpenRegister's `MetricsEngine::render` has concatenated all metric lines
- **WHEN** the final output is generated
- **THEN** the response body MUST end with a trailing newline character (`\n`)

@e2e exclude covered by MetricsControllerTest::testMetricsAreRendered (phpunit): the controller serves the engine's text unchanged, trailing newline included; adding the newline is the engine's

### Requirement: Alerting Threshold Configuration
The system MUST support configurable alerting thresholds that generate Nextcloud notifications when CRM-specific operational bounds are exceeded. These thresholds help operations teams detect anomalies in CRM usage patterns. An administrator SHALL set them on the admin page's Algemeen tab, section Waarschuwingsdrempels (board PqAdmin). The pipeline value drop threshold SHALL be stored as app-config `alert_pipeline_drop_percent`, a whole percentage from 1 to 100; empty SHALL mean no alert.

#### Scenario: Error rate threshold notification
- **GIVEN** the admin has configured an error rate threshold of 5% over 5 minutes
- **WHEN** the error rate exceeds 5% (e.g., 6 out of 100 requests return 5xx)
- **THEN** a Nextcloud notification MUST be sent to admin users
- **AND** the condition MUST be queryable as `pipelinq_error_rate_exceeded 1`

@e2e exclude not built: it needs the request and error counters of API Latency and Request Tracking first

#### Scenario: Pipeline value drop alert
- **GIVEN** the admin has configured a pipeline value drop threshold of 20% day-over-day
- **WHEN** the total pipeline value drops from EUR 500,000 to EUR 380,000
- **THEN** a Nextcloud notification SHOULD be sent to admin users with the percentage drop

@e2e exclude covered by PipelineValueDropAlertTest::testADropOverTheThresholdNotifiesEveryAdmin (phpunit): threshold 20, 500,000 to 380,000 notifies every admin with percent 24 and both values

#### Scenario: The drop is checked once a day against yesterday
- **GIVEN** a pipeline value drop threshold is set
- **WHEN** the background job runs for the first time on a day
- **THEN** the summed value of the open leads MUST be compared with the value kept the day before, and today's value kept
- **AND** later runs that day MUST NOT read or notify again
- **AND** without a value from yesterday nobody SHALL be notified

@e2e exclude covered by PipelineValueDropAlertTest::testADropOverTheThresholdNotifiesEveryAdmin, ::testASecondRunTheSameDayDoesNothing and ::testWithoutYesterdaysValueOnlyTodayIsKept, plus OpenPipelineValueTest::testSumsTheValueOfTheOpenLeads (phpunit): the open leads' values are summed, compared with yesterday's kept value and today's value kept; a second run that day reads nothing and notifies nobody; without yesterday's value nobody is notified

#### Scenario: The notification reads as the board's sample
- **WHEN** the value fell 23% from 412,000 to 317,000
- **THEN** each admin MUST receive "Pipelinq: de pijplijnwaarde daalde 23% ten opzichte van gisteren (van 412.000 naar 317.000 euro)." in Dutch, and the notification SHALL open the pipeline page

@e2e exclude covered by NotifierPipelineValueDropTest::testDutchReadsAsTheBoardsSample (phpunit): with the shipped l10n/nl.json the subject reads 'Pipelinq: de pijplijnwaarde daalde 23% ten opzichte van gisteren (van 412.000 naar 317.000 euro).' and links to the pipeline page

#### Scenario: A threshold out of range is refused
- **WHEN** the admin saves 0, 101 or 2.5 as the drop threshold
- **THEN** the save MUST be refused with "Enter a number from 1 to 100, or leave it empty" and the stored threshold MUST stay as it was

@e2e exclude covered by SettingsServiceDropThresholdTest::testAValueOutOfRangeIsRefused (phpunit): 0, 101 and 2.5 are refused with 'Enter a number from 1 to 100, or leave it empty' and the stored threshold stays 20

### Requirement: Metrics Retention and Storage
Since PHP is request-scoped, counter and histogram data MUST be persisted across requests. For Pipelinq's current scope (gauge-only CRM metrics queried from OpenRegister), this is achieved by live database queries. Future counter/histogram metrics MUST use a durable storage mechanism.

#### Scenario: Gauge metrics are computed live from OpenRegister
- **GIVEN** the engine counts the objects of the sources declared in `src/manifest.json` on every scrape
- **WHEN** the metrics endpoint is scraped
- **THEN** all gauge metrics (clients, contacts, leads, values) MUST reflect the current database state
- **AND** no separate metrics storage table is needed for gauge-only metrics

@e2e exclude covered by tests/Unit/Controller/ObservabilityManifestTest.php::testEveryMetricIsNamedTypedAndDescribedOnce (phpunit) and MetricsControllerTest::testMetricsAreRendered: Pipelinq stores no metric value; the manifest declares sources only and the controller renders the engine's answer on each request

#### Scenario: Future counter storage uses database persistence
- **GIVEN** `pipelinq_requests_total` and `pipelinq_errors_total` are counter metrics that must survive process restarts
- **WHEN** these counters are implemented
- **THEN** they MUST be stored in a durable store (database or shared cache)
- **AND** they MUST NOT rely solely on PHP process memory or APCu (which is cleared on restart)

@e2e exclude not built: no counter metric exists yet, so there is no storage to prove

### Requirement: Nextcloud Dashboard Widget for CRM Metrics
The system MUST register an `OCP\Dashboard\IAPIWidget` that displays key CRM metrics on the Nextcloud dashboard home screen. This provides at-a-glance visibility into CRM health without requiring Grafana or external tooling.

#### Scenario: Dashboard widget shows CRM summary
- **GIVEN** an authenticated user views the Nextcloud dashboard
- **WHEN** the Pipelinq widget is enabled
- **THEN** the widget MUST display: total clients, total leads, total pipeline value, and lead conversion rate

@e2e exclude covered in part by tests/Unit/Dashboard/CrmFiguresWidgetTest.php::testMetadata and ::testAPrivilegedUserIsOfferedTheWidget (phpunit): `CrmFiguresWidget` is registered, titled 'CRM figures' and offered to a privileged user; the four figures (clients, open leads, pipeline value, conversion) are drawn in the browser from the analytics endpoints, and no test reads them

#### Scenario: Dashboard widget links to Pipelinq
- **GIVEN** the user sees the CRM summary widget
- **WHEN** the user clicks the widget
- **THEN** the system MUST navigate to the Pipelinq app dashboard view

@e2e exclude not driven: the widget's click-through is browser behaviour that no test of the widget class reaches

### Requirement: Multi-tenant Metrics Isolation
When multiple Nextcloud instances share the same monitoring infrastructure, metrics MUST be distinguishable by instance. The system MUST support an instance identifier label to prevent metric collision.

#### Scenario: Instance label on all metrics
- **GIVEN** the admin has configured `metrics_instance_id` as `"gemeente-amsterdam"`
- **WHEN** the metrics endpoint is scraped
- **THEN** all metrics MUST include an `instance` label: e.g., `pipelinq_clients_total{instance="gemeente-amsterdam"} 250`

@e2e exclude not built: no `metrics_instance_id` setting exists and the manifest declares no instance label

#### Scenario: Default instance label from Nextcloud
- **GIVEN** no explicit `metrics_instance_id` is configured
- **WHEN** the metrics endpoint is scraped
- **THEN** the `instance` label MUST default to the Nextcloud instance ID from `OC_Util::getInstanceId()` or be omitted (Prometheus adds its own `instance` label from the scrape target)

@e2e exclude not built: the instance label is left to Prometheus's own scrape-target label

### Requirement: Grafana Dashboard Templates
The system MUST provide a Grafana dashboard JSON template that can be imported to visualize all Pipelinq metrics. The template enables operations teams to get production-ready dashboards without manual configuration.

#### Scenario: Dashboard template covers all CRM metrics
- **GIVEN** an operations team imports the Grafana dashboard JSON from the Pipelinq repository
- **WHEN** the dashboard is loaded in Grafana with the Prometheus data source
- **THEN** the dashboard MUST include panels for: client/contact counts, pipeline value over time, lead conversion rate, lead status distribution, service request volume, API error rate, and health status

@e2e exclude not built: the repository ships no Grafana dashboard JSON

#### Scenario: Dashboard template uses standard variables
- **GIVEN** the Grafana dashboard template is imported
- **WHEN** the user configures the dashboard
- **THEN** the template MUST use Grafana variables for: `$datasource` (Prometheus data source), `$instance` (target instance), and `$pipeline` (pipeline filter)

@e2e exclude not built: the repository ships no Grafana dashboard JSON

## Current Implementation Status
- **Implemented -- Prometheus metrics endpoint**: `MetricsController` (`lib/Controller/MetricsController.php`) serves `/api/metrics` by loading the app manifest and rendering it through OpenRegister's `MetricsEngine`, with the Prometheus content type, and answers 503 with a readable comment when the engine is absent. `src/manifest.json` declares the gauges `leads_total` (by status and pipeline), `leads_value_total` (by pipeline), `clients_total`, `contacts_total` and `service_requests_total` (by status).
- **Implemented -- health check endpoint**: `HealthController` (`lib/Controller/HealthController.php`) exposes `/api/health`; the checks (database, and filesystem as degraded-only) are declared in `src/manifest.json` and run by OpenRegister's `HealthCheckExecutor`, which sets the status and the HTTP 200/503.
- **Moved -- metric queries**: the counting and summing that `MetricsRepository` did is now the observability engine's, driven by the `objectCount` and `objectSum` sources in `src/manifest.json`; the class is gone from `lib/`.
- **Moved -- text rendering**: the exposition text, label escaping and trailing newline are rendered by OpenRegister's `MetricsEngine`; `MetricsFormatter` is gone from `lib/`.
- **Implemented -- route registration**: Routes for `/api/metrics` (GET) and `/api/health` (GET) are registered in `appinfo/routes.php`.
- **Not implemented -- token-based metrics authentication**: No support for `Authorization: Bearer <token>` access to the metrics endpoint for external scrapers.
- **Not implemented -- OpenRegister dependency check**: `HealthController` does not verify that the OpenRegister app is enabled or that the Pipelinq register is configured.
- **Not implemented -- conversion rate metric**: No `pipelinq_conversion_rate` gauge is computed or exposed.
- **Not implemented -- HTTP request counters and histograms**: No middleware tracks per-request duration as histogram data or increments request counters with method/endpoint/status labels.
- **Not implemented -- error counters**: No `pipelinq_errors_total` counter by error type.
- **Implemented -- pipeline value drop alert** (pipeline-value-drop-alert): `PipelineValueDropAlert` + `PipelineValueDropJob` compare the open pipeline value with yesterday's once a day and notify the admins; threshold `alert_pipeline_drop_percent` on Algemeen > Waarschuwingsdrempels.
- **Not implemented -- error rate threshold**: needs the request/error counters (API Latency and Request Tracking) first.
- **Implemented -- Nextcloud dashboard widget**: `CrmFiguresWidget` (`lib/Dashboard/CrmFiguresWidget.php`) shows four CRM figures on the Nextcloud dashboard. It is a script widget reading the analytics endpoints, not an `IAPIWidget` over the metrics.
- **Not implemented -- Grafana dashboard template**: No JSON template provided in the repository.
- **Not implemented -- multi-tenant instance labels**: No configurable instance identifier on metrics.

## Standards & References
- Prometheus text exposition format: https://prometheus.io/docs/instrumenting/exposition_formats/
- OpenMetrics specification: https://openmetrics.io/
- Kubernetes health check conventions: `/health` (liveness), `/ready` (readiness)
- Nextcloud dashboard widgets: `OCP\Dashboard\IAPIWidget`
- Nextcloud server monitoring: `/ocs/v2.php/apps/serverinfo/api/v1/info`
- OpenRegister production-observability spec: shared patterns for MetricsController, HealthController, MetricsService
- Shared pattern: `opencatalogi`, `openregister`, `procest` prometheus-metrics specs follow the same structural pattern
- Cross-reference: OpenRegister `MetricsService` for counter persistence patterns (APCu + database flush)
- Grafana dashboard provisioning: https://grafana.com/docs/grafana/latest/dashboards/build-dashboards/import-dashboards/

## Specificity Assessment
Specific -- the metric names, types, labels and sources are declared in `src/manifest.json` and checked by `ObservabilityManifestTest`; rendering belongs to OpenRegister's observability engine. Remaining work focuses on conversion rate calculation, request/error counters, OpenRegister dependency health, authentication options, and dashboard integration.

### Requirement: One check reports the state of every configured connection

The system SHALL offer one health check that lists each configured connection, says whether it answers, and gives the reason when it does not.

#### Scenario: One connection refuses its token

- GIVEN OpenRegister, mail and a Matomo source are configured
- AND the Matomo source refuses its token
- WHEN an administrator runs the connection health check
- THEN every configured connection is listed
- AND Matomo is marked failing with the refusal as its reason
- AND the other connections are marked working
