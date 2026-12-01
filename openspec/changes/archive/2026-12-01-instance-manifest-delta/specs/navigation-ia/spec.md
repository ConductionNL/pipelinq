## ADDED Requirements

### Requirement: An install can carry its own manifest delta

Pipelinq SHALL read an app setting `manifest_delta` holding a keyed structural delta in the format Buildiq writes,
and SHALL merge it over the built manifest at boot, before Buildiq's persisted override. A setting that is absent,
not valid JSON, or not a JSON object SHALL leave the manifest unchanged, and a delta SHALL never stop the app from booting.

#### Scenario: A story renames its navigation
- **GIVEN** `manifest_delta` is `{"menu":[{"id":"OrganisationsMenu","label":"Ondernemingen"}]}`
- **WHEN** a user opens Pipelinq
- **THEN** the Organisations menu item SHALL read "Ondernemingen"

#### Scenario: A story removes a menu item
- **GIVEN** `manifest_delta` removes `AppointmentsMenu` with `$op: remove`
- **THEN** the navigation SHALL NOT show Appointments

#### Scenario: A broken setting changes nothing
- **GIVEN** `manifest_delta` is `{not json`
- **THEN** the page SHALL carry an empty delta and the navigation SHALL be the profile's own

#### Scenario: The KvK story speaks to a register's KCC
- **GIVEN** the `kvk` example set is installed
- **THEN** the navigation SHALL show Mijn verzoeken, Wachtrij KCC, Verzoeken, Personen and Ondernemingen
- **AND** SHALL NOT show Afspraken, Gemeenten or Inwoners en bedrijven
