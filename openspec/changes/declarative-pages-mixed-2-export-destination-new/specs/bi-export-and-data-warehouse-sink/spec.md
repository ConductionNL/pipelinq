## ADDED Requirements

### Requirement: The export destination pages are a declared form page
The system MUST declare `ExportDestinationNew` (route `/export/destinations/new`) and `ExportDestinationDetail` (route `/export/destinations/:id`) in the manifest as `type: "form"` pages over the `exportDestination` schema, with no component of their own. The credential fields (OpenConnector source, path template, compression, naming convention, encryption) MUST show only when the destination type is not `mail`. The detail page MUST read and save the destination in the route and MUST offer Test connection with the same rights check as the export controller.

#### Scenario: The new page is a form page with transport-conditional fields
- **GIVEN** the page `ExportDestinationNew` on `/export/destinations/new`
- **WHEN** it loads
- **THEN** the manifest declares it as a form page with a type select and credential fields shown only for a type that is not `mail`
- **AND** `ExportDestinationFormView` is not a routed `type: "custom"` page

#### Scenario: The detail page is the same form page in edit mode
- **GIVEN** the page `ExportDestinationDetail` on `/export/destinations/:id`
- **WHEN** it loads
- **THEN** the manifest declares it as the same form page in edit mode, reading and saving the destination in the route
- **AND** `ExportDestinationFormView` is not a routed `type: "custom"` page

#### Scenario: Every function stays reachable
- **GIVEN** a saved destination open on its detail page
- **WHEN** the user clicks Test connection
- **THEN** the export controller tests that destination and the result is shown as a success or an error

#### Scenario: A destination that cannot be read
- **GIVEN** a destination id that does not exist or that the reader may not see
- **WHEN** the detail page loads
- **THEN** the form page shows its load refusal and no form
