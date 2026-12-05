---
kind: config
---

# Proposal: frankendesk-organisation-page

## Summary

Board frankendesk/PqOrganisation (design-system `screens-src/frankendesk`) draws Stadt Freiburg's organisation page in
Pipelinq. Live La Frankendesk opens the generic client page with the municipal contact centre's words: breadcrumb
Residents and businesses, the six KPI tiles, the pills Organisation and the open ticket count, a KvK side card. The
`frankendesk` example set's `manifest_delta` (already setting the navigation) now also patches page `ClientDetail` so
the install carries the board's words and parts. No code changes.

## Scope

- `lib/Settings/example-sets/frankendesk.json`: a `ClientDetail` entry in the delta: breadcrumb, pills, organisation id,
  band without KPI tiles, the board's tabs, retitled cards with the board's facts and columns, fewer side cards.
- A vitest that merges the delta over the page.

## Out of scope

- Werkplekken tab, Traject (phase steps), Volgende actie and Team side cards: no widget renders them yet.
- Header actions Bewerken / Nieuwe zaak: the header actions array is not keyed, so relabelling means resending it.
- Data the client schema does not carry (relatie sinds, werkplekken, identiteit, facturatie, a second language).
