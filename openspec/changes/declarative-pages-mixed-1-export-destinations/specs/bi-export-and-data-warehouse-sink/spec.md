## ADDED Requirements

### Requirement: The export destination list is a declared index page
The system MUST declare `ExportDestinations` (route `/export/destinations`) in the manifest as a `type: "index"` page over the `exportDestination` schema with no component of its own. It MUST keep the tab strip over jobs, destinations and runs, open a destination's detail page from a row, start a new destination from the header, and offer Test connection on every row with the export controller's rights check.

#### Scenario: The page is declared, not hand-written
- **GIVEN** the app's manifest
- **WHEN** the `ExportDestinations` entry is read
- **THEN** its type is `index`, it names no component, and `ExportDestinationsView` is not registered

#### Scenario: Test connection says whether the connection works
- **GIVEN** the destination list
- **WHEN** the user chooses Test connection on a row
- **THEN** the export controller tests that destination
- **AND** the page says "Connection valid" when the answer is valid and "Connection failed" when it is not
- **AND** the list is read again so the validation status shows the result
