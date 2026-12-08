---
kind: code
depends_on: []
---

# Proposal: task-templates-admin

Board PqAdmin draws a **Taaksjablonen** section on the Algemeen tab, after Eigen klantvelden: "Vullen het taakformulier vooraf in voor terugbelverzoeken. Medewerkers kiezen een sjabloon op de taak en mogen elk veld aanpassen.", a table (Sjabloon, Vult in, Gebruikt 30 dagen), Sjabloon toevoegen, Bewerken and Verwijderen with a confirmation. `callback-management` requires task templates managed by administrators (Requirement: Task Templates), but nothing was built: there is no screen and the task create dialog offers no template. The live-pipelinq-5 pixel pass (7 Dec) lists it under Open: "PqAdmin Algemeen ... Taak-/Verzoek-/Notitiesjablonen ... none is built".

OpenRegister already keeps record templates (`/api/record-templates`: name, register, schema, values, visibility; only the owner or an administrator changes one) and nextcloud-vue's create dialog already offers them ("Start from a template", CnIndexPage `recordTemplates`). So pipelinq stores no template of its own.

## What changes

1. **Taaksjablonen on Algemeen** (board PqAdmin), administrators only: the crmTask record templates in a table (name, and what each fills in, in words: type, priority, group, subject), a form to add or edit one (name, subject, type, priority, group, description) and a delete that asks first. A template is saved public, so every agent who may create tasks is offered it.
2. **The Tasks page create dialog offers the templates** (`recordTemplates: true` on the Tasks index page): an agent picks one, the form fills, every field stays editable.

## Out of scope (follow-ups, tasks left open)

- The term ("termijn 2 werkdagen"): a template holds fixed values, so a relative deadline needs a relative-date value in OpenRegister record templates first.
- "Gebruikt, 30 dagen" and the "0 keer, nog nodig?" label: the create dialog does not yet record which template a record started from (nextcloud-vue and OpenRegister).
- Verzoeksjablonen and Notitiesjablonen: their own changes.

## Rollback

Revert the PR; the record templates stay in OpenRegister and stay offered by nothing.
