# The kvk story's call screen names its side cards Ondernemer and Onderneming

## Why
Board kvk/PqContactMoment draws the caller as Ondernemer and the company as Onderneming, with KVK-nummer, Vestigingsnummer, Activiteit (SBI) and Bezoekadres, and an Open link to the company page. The live side column read Caller and Client, the client card with its phone and contact preference.

## What changes
- Lock bump to @conduction/nextcloud-vue ^2.279.0, which carries record-notes `pickers` (#2623, used by kvk-call-conversation-panel) and `sideColumn` keyed by id in `mergeManifestDelta` (#2625). sbom follows.
- kvk `manifest_delta`, page `TicketDetail`, `sideColumn` (now merged by card id): `call-person` titled Ondernemer; `side-cm-client` titled Onderneming with the register fields above, its link Open to OrganisationDetail. Every other card is inherited unchanged.

Base manifest and the Zuiddrecht story unchanged.
