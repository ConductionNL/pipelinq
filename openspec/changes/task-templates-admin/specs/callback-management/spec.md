# callback-management Delta: task-templates-admin

**Scope**: an administrator keeps the task templates on the admin page (board PqAdmin, Algemeen > Taaksjablonen), and the Tasks page's create dialog offers them.

## ADDED Requirements

### Requirement: An admin keeps the task templates on the admin page (REQ-TTA-001)

The admin page MUST offer a "Taaksjablonen" section after Eigen klantvelden, for administrators only, listing every task template (an OpenRegister record template of register `pipelinq`, schema `crmTask`) with its name and what it fills in, in words. An administrator MUST be able to add a template with a name and at least one of subject, type, priority, group and description, edit it, and delete it after a confirmation that names it. A template MUST be saved public, so every user who may create tasks is offered it. A template's name MUST have at most 255 characters.

#### Scenario: Admin adds a task template

- **GIVEN** an administrator on Algemeen > Taaksjablonen
- **WHEN** they add "Terugbellen over vergunningsstatus" with type Terugbelverzoek, priority Normaal and group "Afdeling Vergunningen"
- **THEN** OpenRegister keeps a public record template of `pipelinq`/`crmTask` with those values
- **AND** the table lists "Terugbellen over vergunningsstatus" with "Callback request · priority Normal · Afdeling Vergunningen"

#### Scenario: Admin deletes a task template

- **WHEN** the administrator presses Verwijderen on "Afspraak bevestigen"
- **THEN** the page asks 'Delete template "Afspraak bevestigen"?' and deletes it only on confirmation

#### Scenario: A template without values is refused

- **WHEN** the administrator saves a template with a name and nothing to fill in
- **THEN** the page says "A template fills in at least one field." and saves nothing

### Requirement: An agent starts a task from a template (REQ-TTA-002)

The Tasks page's create dialog MUST offer the task templates the user may use. Choosing one MUST fill the form with its values, and the agent MUST be able to change every field before saving.

#### Scenario: Agent plans a callback from a template

- **GIVEN** the template "Terugbellen over vergunningsstatus"
- **WHEN** an agent presses Plan a callback and chooses the template
- **THEN** the form shows its subject, priority and group, and the agent can change them before saving
