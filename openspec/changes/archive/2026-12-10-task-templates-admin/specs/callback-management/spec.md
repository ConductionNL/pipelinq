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

### Requirement: A task template sets a term in working days (REQ-TTA-003)

A task template MAY set a term: a whole number of working days from 1 to 365 (board PqAdmin, Taaksjablonen, "termijn 2 werkdagen"). The template SHALL keep it as the deadline value `@today+<n>wd`, and the create dialog SHALL fill the task's deadline with the moment that many working days (Monday to Friday) after the template is picked (nextcloud-vue CnFormDialog, form-dialog "A record template can hold a date relative to today"). The table SHALL name it as "term <n> working days" in Fills in. Any other term SHALL be refused with "The term is a whole number of working days from 1 to 365." and not saved.

#### Scenario: A callback within two working days

- **GIVEN** an admin adds the task template "Terugbellen over vergunningsstatus" with term 2
- **THEN** OpenRegister keeps the template with `deadline: "@today+2wd"`
- **AND** the table reads "term 2 working days" under Fills in
- **WHEN** an agent picks the template on Thursday 10 December 2026 at 10:30
- **THEN** the task's deadline reads Monday 14 December 2026, 10:30

#### Scenario: A term of zero is refused

- **WHEN** the admin types 0 as the term
- **THEN** the form names "The term is a whole number of working days from 1 to 365." and does not save

### Requirement: The task templates say how often they were used (REQ-TTA-004)

A task SHALL remember the template it was started from in `recordTemplate`, a crmTask property hidden on forms and pages and marked `x-openregister-record-template`, which nextcloud-vue's create dialog fills with the picked template's id, OpenRegister's numeric `id` and not its uuid, so the count filters on that id (form-dialog "A record remembers the template it started from"). The Taaksjablonen table SHALL carry a column "Used, 30 days" (board: Gebruikt, 30 dagen) with the number of tasks started from each template whose creation lies in the last 30 days, counted by OpenRegister (the crmTask list filtered on `recordTemplate` and `@self[created][gte]`, its total). A template used 0 times SHALL read "0 times, still needed?". A count that cannot be read SHALL leave the cell empty.

#### Scenario: A template nobody used

- **GIVEN** the task template "Afspraak bevestigen" started no task in the last 30 days
- **WHEN** the admin opens Taaksjablonen
- **THEN** its row reads "0 times, still needed?" under Used, 30 days

#### Scenario: A template in use

- **GIVEN** three tasks were started from "Terugbellen over vergunningsstatus" this month
- **THEN** its row reads "3 times"
