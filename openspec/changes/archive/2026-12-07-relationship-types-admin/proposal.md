---
kind: code
depends_on: []
---

# Proposal: relationship-types-admin

The admin page's Algemeen tab draws a **Relatietypen** section on board PqAdmin (design-system `preview/screens/boards/PqAdmin.html`), and `contact-relationship-mapping` already requires it ("Requirement: Relationship types [V1]", scenarios Custom / Edit / Delete relationship type). Nothing of it is built: the types are a constant in `ContactRelationships.vue`, mirrored by a constant in `RelationshipTypes.php` (live-pipelinq-5 pixel pass, Open: "PqAdmin Algemeen ... Relatietypen ... none is built").

## What changes

1. **The types are configuration.** One app-config key `relationship_types` holds the list as JSON (each type: `value`, `label`, `inverse`, `category`, `symmetric`, the party kind at each end `from`/`to`). Empty means the shipped defaults, so nothing changes on an instance until an admin saves.
2. **Relatietypen on Algemeen** (board PqAdmin): a table of type pairs, Type, Omgekeerd, Tussen (Persoon en persoon, Persoon en organisatie, Organisatie en organisatie) and Bewerken, and an add row with the same three fields and Toevoegen. Editing changes the labels only; the identifier stays (spec: label is display-only). Deleting is refused while relationships use the type, naming how many.
3. **One source.** The contact/client relationship picker and the server's end-kind guard (`RelationshipEndsGuard` through `RelationshipTypes`) read the configured list, so an added type is offered and its ends are checked.

## Out of scope

The other unbuilt Algemeen sections the board draws (Eigen klantvelden, sjablonen, Schattingsschalen, SLA-beleid, Feestdagenkalender, Offertes, Waarschuwingsdrempels, Scorecriteria) are separate changes.

## Rollback

Clear `relationship_types`; the shipped defaults apply again.
