---
kind: code
depends_on: [task-templates-admin]
---

# Proposal: request-templates-admin

Board PqAdmin draws a **Verzoeksjablonen** section on the Algemeen tab, after Taaksjablonen: "Vullen het formulier Nieuw verzoek vooraf in. Een sjabloon heeft een naam, een titel of titelpatroon, omschrijving, categorie, prioriteit, kanaal en eventueel een pijplijn.", a table (Naam, Titel, Categorie, Prioriteit/kanaal/pijplijn), Sjabloon toevoegen, Bewerken and Verwijderen. Board PqNewRequest draws the other end: a **Sjabloon** select at the top of New request ("Geen sjabloon" and the templates) with the note "Vult categorie, prioriteit en kanaal vooraf in; wat je zelf al invulde blijft staan. De titel wordt "Melding: {locatie}", vul de locatie in." The live-pipelinq-5 pixel pass (7 Dec) lists both as Open: "PqAdmin Algemeen ... Verzoek-...sjablonen ... none is built" and "PqNewRequest: Sjabloon select (needs request templates)".

As for task templates, OpenRegister keeps the templates (record templates of `pipelinq`/`ticket`, `/api/record-templates`); pipelinq stores none of its own.

## What changes

1. **Verzoeksjablonen on Algemeen** (board PqAdmin), administrators only: the ticket record templates with the board's columns, a form to add or edit one (name, title or title pattern, description, category, priority, channel, pipeline) and a delete that asks first. Saved public. The section is the record-template section Taaksjablonen uses, now shared (`RecordTemplateSection`, `recordTemplateAdmin.js`).
2. **New request offers the templates** (board PqNewRequest): a Sjabloon select above "What is it?" when there is a template. Choosing one fills every field the agent has not changed since the form opened; what the agent filled in stays. The note under it names the fields it filled and, for a title pattern, the placeholder to fill in.

## Out of scope

Notitiesjablonen (its own change). Filling the title pattern's placeholder from other fields: the agent replaces it.

## Rollback

Revert the PR; the record templates stay in OpenRegister and stay offered by nothing.
