# example-data (delta)

## ADDED Requirements

### Requirement: The frankendesk example set shapes the organisation page as board PqOrganisation draws it

The `frankendesk` example set's `manifest_delta` MUST patch page `ClientDetail` with the board's breadcrumb, pills,
tabs and card titles, and MUST NOT change the page for an install without the set.

#### Scenario: Inês opens Stadt Freiburg

- GIVEN the `frankendesk` example set is installed
- WHEN Inês opens Stadt Freiburg from Organisaties
- THEN the breadcrumb reads Organisaties and the pills read Gemeente and In onboarding
- AND the header shows the organisation id and no KPI tiles
- AND the tabs read Overzicht, Contactpersonen, Zaken, Contactmomenten and Documenten
- AND the overview shows Kerngegevens, Contactpersonen, Zaken and Contactmomenten
- AND there is no KvK side card

#### Scenario: Another install keeps its client page

- GIVEN an install without the `frankendesk` example set
- THEN `manifest_delta` is unset and the client page is as before
