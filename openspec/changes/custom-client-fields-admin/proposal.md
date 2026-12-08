---
kind: code
depends_on: []
---

# Proposal: custom-client-fields-admin

The admin page's Algemeen tab draws an **Eigen klantvelden** section after Relatietypen on board PqAdmin (design-system `screens-src/zuiddrecht/PqAdmin.dc.html`, section `pq-s-cf`): a table Veld / Type / Bijzonderheden with Bewerken and Verwijderen per field (Contractnummer, Tekst, at most 50 characters; Accountniveau, Keuzelijst, Brons, Zilver, Goud, Platina, filterable and sortable in the client list; Contract verloopt, Datum), an add form (Label, Type Keuzelijst/Tekst/Datum/Getal, Opties door komma's gescheiden, Veld toevoegen), the line "Een eigen veld komt in het klantschema in OpenRegister en daarmee in het formulier, de detailpagina, de CSV-export en de kolomkoppeling bij importeren", and a delete confirmation that names how many clients lose their value ("Veld "Oud ID" verwijderen? 30 klanten hebben hier een waarde; die gaat verloren."). Nothing of it is built (live-pipelinq-5 pixel pass 7 Dec 2026, Open item PqAdmin Algemeen Eigen klantvelden). client-management's Requirement "Client Custom Fields" asks for the same and is marked not implemented.

The client pages already show and fill every property an administrator adds to the client schema (Requirement "A field an administrator adds to the client schema shows on the client pages"). What is missing is the place to add it.

## What changes

1. **The field rules** (`ClientCustomFields`): a field has a label, a key made from the label (camelCase, ASCII), a type (text, choice, date, number), a maximum length for text (1 to 1000, optional) and the options of a choice (2 to 50, each at most 80 characters, no doubles). A key that the client schema already carries for something else is refused, as is a label that leaves no key. The field becomes a schema property: text `{type: string, maxLength}`, choice `{type: string, enum, facetable: true}`, date `{type: string, format: date}`, number `{type: number}`, with the label as `title`.
2. **Saving writes the client schema** (`ClientCustomFieldService`, `GET/POST /api/settings/client-fields`, `PUT/DELETE /api/settings/client-fields/{key}`, `GET /api/settings/client-fields/{key}/usage`, admin only): the property is written on the client schema in OpenRegister first, then the field list is stored as app config `client_custom_fields`; when the schema cannot be saved nothing is stored (503). A re-import of the register keeps the fields (`ConfigFileLoaderService`). Editing keeps the key, so stored values stay.
3. **Deleting names its cost and clears the values**: the usage answer counts the clients with a value; deleting removes the property and the stored field, and a queued job (`ClientCustomFieldPurgeJob`, as the administrator) empties the field on every client that had it.
4. **Eigen klantvelden on Algemeen** after Relatietypen (board PqAdmin): the table with each field's details in words, add and edit in one form, the delete confirmation with the count.

## Out of scope

The board's "herinnering 30 dagen vooraf" on a date field (a reminder needs a notification job of its own; follow-up). The CSV export and import mapping read the client schema where they already do; this change does not alter them.

## Rollback

Delete the fields on the page (or the app-config key `client_custom_fields`) and re-import the register: the client schema carries only the shipped properties again.
