---
kind: code
depends_on: []
---

# Proposal: note-templates-admin

The admin page's Algemeen tab draws a **Notitiesjablonen** section on board PqAdmin (design-system `screens-src/zuiddrecht/PqAdmin.dc.html`): a table of templates (Naam, Voor, Soort notitie, Bewerken / Verwijderen) with "Sjabloon toevoegen" in the header. `entity-notes` already requires it ("Requirement: Note Templates [Enterprise]": select a template, templates by entity type, custom templates managed by admin) and lists "Note templates -- no template system" as a gap. Nothing of it is built.

## What changes

1. **The templates are configuration.** One app-config key `note_templates` holds the list as JSON (each template: `id`, `name`, `for` = `all` | `client` | `lead`, `kind` = `note` | `call` | `email` | `meeting`, `body`). Empty means the five shipped templates the board draws (Eerste contact, Terugbelgesprek, Klachtafhandeling, Kwalificatiegesprek, Voorstel verstuurd); an empty JSON list means none. A malformed list is refused on save (400) and the stored list stays.
2. **Notitiesjablonen on Algemeen** (board PqAdmin, after Relatietypen's group and before Toegankelijkheidsverklaring): the table, an add / edit form (name, for, kind of note, text) and delete after confirmation.
3. **The note box offers them.** `GET /api/note-templates?for=<kind>` (CRM users) answers the templates for that kind and the generic ones. The notes widgets on a lead (`lead-notes`) and a client (`client-notes`) point nextcloud-vue's existing `templateSource` at it, so their note box shows "Start from a template"; picking one fills an empty note with its text.

## Out of scope

- The template's kind of note is shown and stored for the admin; OpenRegister notes carry no kind, so picking a template does not set one.
- Taaksjablonen and Verzoeksjablonen (the other two template sections on the board) are separate changes.

## Rollback

Clear `note_templates`; the shipped templates apply again. Remove the two `templateSource` props to take the menu off the note boxes.
