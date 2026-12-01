# example-data (delta)

## ADDED Requirements

### Requirement: The frankendesk example set names the bureau's Pipelinq navigation

The `frankendesk` example set MUST set the app setting `manifest_delta` to a keyed manifest delta that gives the
navigation the words of board frankendesk/Sidebar, and MUST NOT name the municipal contact centre items.

#### Scenario: The bureau sees its own navigation

- GIVEN the `frankendesk` example set is installed
- WHEN Inês opens Pipelinq
- THEN the navigation shows Dashboard, Mijn opvolging and Opvolging team
- AND under Relaties: Organisaties, Personen, Contactmomenten
- AND under Trajecten: Onboardings and Verlengingen
- AND the primary button reads Nieuw contactmoment
- AND there is no Vragen en meldingen, Afspraken or Gemeenten entry

#### Scenario: Another install keeps its menu

- GIVEN an install without the `frankendesk` example set
- THEN `manifest_delta` is unset and the navigation is the simple profile as before
