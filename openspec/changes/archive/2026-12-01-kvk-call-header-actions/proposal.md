# The kvk story's call screen carries its call actions

## Why
Board kvk/PqContactMoment draws a running call with three buttons in the header: Doorverbinden, Terugbelverzoek and, as the primary action, Contactmoment afronden. The live page showed the generic ticket header, with closing hidden in the Actions menu. The Zuiddrecht board for the same page keeps that generic header (Contact vastleggen, Bewerken, Meer), so the change belongs to the kvk story, not to the base manifest.

## What changes
Configuration only, in the kvk example set's `manifest_delta` (page `TicketDetail`), using the library's existing detail action model:
- `quickActions`: `call-transfer` (open-form on the generic pass-on endpoint, labelled Doorverbinden) and `callback-request` (open-form creating a `crmTask` of type `callbackRequest`, linked to the contact moment and its client). Both visible only on an interaction ticket in progress.
- `primaryActionByStage.in_progress`: `finish-contact-moment`, a `transition` action on the ticket lifecycle's `close` move, labelled Contactmoment afronden, visible only on an interaction ticket.

Nothing new in PHP or JS; the base manifest and the Zuiddrecht story are unchanged.
