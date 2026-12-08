# request-management Delta: request-templates-admin

**Scope**: an administrator keeps the request templates on the admin page (board PqAdmin, Algemeen > Verzoeksjablonen), and New request offers them (board PqNewRequest, Sjabloon).

## ADDED Requirements

### Requirement: An admin keeps the request templates on the admin page (REQ-RTA-001)

The admin page MUST offer a "Verzoeksjablonen" section after Taaksjablonen, for administrators only, listing every request template (an OpenRegister record template of register `pipelinq`, schema `ticket`) with its name, its title, its category and its priority, channel and pipeline in words. An administrator MUST be able to add a template with a name and at least one of title, description, category, priority, channel and pipeline, edit it, and delete it after a confirmation that names it. A template MUST be saved public. A title MUST have at most 255 characters and MAY hold a placeholder in braces ("Melding: {locatie}").

#### Scenario: Admin adds a request template

- **GIVEN** an administrator on Algemeen > Verzoeksjablonen
- **WHEN** they add "Melding openbare ruimte" with title "Melding: {locatie}", category Openbare ruimte, priority Normaal and channel Website
- **THEN** OpenRegister keeps a public record template of `pipelinq`/`ticket` with those values
- **AND** the table lists "Melding openbare ruimte", "Melding: {locatie}", "Openbare ruimte" and "Normal · Website"

#### Scenario: Admin deletes a request template

- **WHEN** the administrator presses Verwijderen on "Klacht over dienstverlening"
- **THEN** the page asks 'Delete template "Klacht over dienstverlening"?' and deletes it only on confirmation

### Requirement: New request starts from a request template (REQ-RTA-002)

New request MUST offer a Sjabloon select above the kind of ticket when at least one request template is offered to the user, with "No template" first. Choosing a template MUST fill every field the template gives that the agent has not changed since the form opened, and MUST leave every field the agent changed as it is. The form MUST say which fields the template filled and, when the title holds a placeholder, which placeholder to fill in.

#### Scenario: Agent starts a report from a template

- **GIVEN** the template "Melding openbare ruimte" (title "Melding: {locatie}", category, priority, channel)
- **AND** an agent on New request who already chose channel Telefoon
- **WHEN** they choose the template
- **THEN** the title reads "Melding: {locatie}" and category and priority are the template's
- **AND** the channel stays Telefoon
- **AND** the form says 'Fills in category and priority in advance; what you filled in yourself stays. The title becomes "Melding: {locatie}", fill in the locatie.'

#### Scenario: No templates, no select

- **GIVEN** no request template is offered to the agent
- **THEN** New request shows no Sjabloon select
