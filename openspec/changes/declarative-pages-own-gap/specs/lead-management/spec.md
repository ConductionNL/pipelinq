## ADDED Requirements

### Requirement: The leads list reads its thresholds from the app config

The `config` initial state SHALL carry `lead_stale_threshold_days`: the stored setting when it is a positive whole
number, else 14. The Leads index page SHALL read it through `@config.lead_stale_threshold_days` in its Out of date
quick filter and its footer note, so the page needs no host component to read the settings.

#### Scenario: A configured threshold

- **GIVEN** an admin set the stale threshold to 21 days
- **WHEN** a page of the app loads
- **THEN** the `config` initial state carries `lead_stale_threshold_days: 21`

#### Scenario: An unusable stored value

- **GIVEN** the stored threshold is `0`, empty or not a whole number
- **WHEN** a page of the app loads
- **THEN** the `config` initial state carries `lead_stale_threshold_days: 14`

#### Scenario: A page of another app

- **GIVEN** a user opens a page of another app, such as Files
- **WHEN** the page loads
- **THEN** the `config` initial state carries neither `lead_stale_threshold_days` nor `defaultPipeline`, and no pipeline
  is read or lead counted for it
