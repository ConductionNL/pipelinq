# Proposal: La Frankendesk's organisation carries its contact moments and notes as board PqOrganisation draws them

## Why
Board PqOrganisation shows Stadt Freiburg with six contact moments (the newest four on the overview, each with its
channel as a pill: Chat, E-mail, Gesprek, Telefoon, and an Alles link) and two notes (Inês yesterday 16:40, Sofia
Oliveira on 26 November). The frankendesk example set seeds four moments, two of them with the channel `telefoon`,
which the feed's icon map does not know, and no notes.

## What changes
- Configuration and example data only, in `lib/Settings/example-sets/frankendesk.json`. No PHP or JS changes.
- Two older moments (day -6: the application by e-mail, the introduction call), so the organisation has six.
- Each moment names its contact person (`contact`) and a channel the feed maps (`chat`, `email`, `video`, `phone`).
- The `manifest_delta` sets the `client-latest-moments` feed to the newest four, the channel as a pill with the
  board's words, an Alles link to the Contactmomenten tab and the date as its meta.
- Two OpenRegister object notes on the client, which the Notities card (notes integration) reads.

## Not in scope
Kerngegevens fields Werkplekken, Identiteit and Facturatie (the client schema has no such fields), Traject,
Volgende actie, Team, the documents (5) and the cases 2026-0401 / 2026-0420 (dossiq).
