# prometheus-metrics Delta: pipeline-value-drop-alert

**Status**: draft
**Scope**: the pipeline value drop threshold is set on the Algemeen tab (board PqAdmin, section Waarschuwingsdrempels) and checked once a day.

## MODIFIED Requirements

### Requirement: Alerting Threshold Configuration
The system MUST support configurable alerting thresholds that generate Nextcloud notifications when CRM-specific operational bounds are exceeded. These thresholds help operations teams detect anomalies in CRM usage patterns. An administrator SHALL set them on the admin page's Algemeen tab, section Waarschuwingsdrempels (board PqAdmin). The pipeline value drop threshold SHALL be stored as app-config `alert_pipeline_drop_percent`, a whole percentage from 1 to 100; empty SHALL mean no alert.

#### Scenario: Error rate threshold notification
- **GIVEN** the admin has configured an error rate threshold of 5% over 5 minutes
- **WHEN** the error rate exceeds 5% (e.g., 6 out of 100 requests return 5xx)
- **THEN** a Nextcloud notification MUST be sent to admin users
- **AND** the condition MUST be queryable as `pipelinq_error_rate_exceeded 1`

#### Scenario: Pipeline value drop alert
- **GIVEN** the admin has configured a pipeline value drop threshold of 20% day-over-day
- **WHEN** the total pipeline value drops from EUR 500,000 to EUR 380,000
- **THEN** a Nextcloud notification SHOULD be sent to admin users with the percentage drop

#### Scenario: The drop is checked once a day against yesterday
- **GIVEN** a pipeline value drop threshold is set
- **WHEN** the background job runs for the first time on a day
- **THEN** the summed value of the open leads MUST be compared with the value kept the day before, and today's value kept
- **AND** later runs that day MUST NOT read or notify again
- **AND** without a value from yesterday nobody SHALL be notified

#### Scenario: The notification reads as the board's sample
- **WHEN** the value fell 23% from 412,000 to 317,000
- **THEN** each admin MUST receive "Pipelinq: de pijplijnwaarde daalde 23% ten opzichte van gisteren (van 412.000 naar 317.000 euro)." in Dutch, and the notification SHALL open the pipeline page

#### Scenario: A threshold out of range is refused
- **WHEN** the admin saves 0, 101 or 2.5 as the drop threshold
- **THEN** the save MUST be refused with "Enter a number from 1 to 100, or leave it empty" and the stored threshold MUST stay as it was
