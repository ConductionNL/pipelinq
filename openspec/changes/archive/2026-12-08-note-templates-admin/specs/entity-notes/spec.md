# entity-notes Delta: note-templates-admin

**Status**: draft
**Scope**: the note templates become configuration an admin edits on the Algemeen tab (board PqAdmin, section Notitiesjablonen), offered in the note box of a lead and a client.

## MODIFIED Requirements

### Requirement: Note Templates [Enterprise]

The system MUST provide predefined note templates for common CRM interaction patterns, reducing data entry time and ensuring consistent note quality. The templates SHALL be stored as one app-config value `note_templates` (a JSON list; each template has `id`, `name`, `for` = `all`, `client` or `lead`, `kind` = `note`, `call`, `email` or `meeting`, and `body`). An empty value SHALL mean the shipped templates; an empty JSON list SHALL mean no templates. A list that is not a JSON list of complete templates with unique ids SHALL be refused on save, leaving the stored list unchanged. `GET /api/note-templates?for=<kind>` SHALL answer a CRM user the templates whose `for` is `all` or that kind, and refuse anyone else with 403.

#### Scenario: Select a note template
- **GIVEN** the user is composing a new note on a lead or a client
- **WHEN** the user opens "Start from a template" above the note box
- **THEN** the templates for that record and the generic ones MUST be listed by name
- **AND** selecting a template MUST fill the empty note with the template text including its placeholder markers (e.g., `[naam]`, `[omschrijving van de klacht]`)

#### Scenario: Template content varies by entity type
- **GIVEN** the user is on a lead detail page
- **WHEN** the user opens the templates list
- **THEN** lead templates MUST be shown (Kwalificatiegesprek, Voorstel verstuurd)
- **AND** generic templates (Eerste contact, Terugbelgesprek) MUST also be shown
- **AND** client templates (Klachtafhandeling) MUST NOT be shown

#### Scenario: Shipped templates
- **GIVEN** no admin has saved note templates
- **THEN** Eerste contact (all, call), Terugbelgesprek (all, call), Klachtafhandeling (client, note), Kwalificatiegesprek (lead, call) and Voorstel verstuurd (lead, email) MUST be available

#### Scenario: Custom templates managed by admin
- **GIVEN** an admin user opens the Algemeen tab of the Pipelinq admin page
- **THEN** the "Note templates" section MUST list every template with its name, for which record (All, Client, Lead) and kind of note
- **AND** the admin MUST be able to add a template (name, for, kind of note, text), edit one (its id stays) and delete one after confirming
- **AND** a template without a name or text, or with a name already in use, MUST NOT be saved
