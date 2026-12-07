# The ticket's contact dialog records the result and a transfer

## Why
Board PqTicketLogContact draws three fields in the ticket's "Contact vastleggen" dialog that the live dialog lacked (pixel pass live-pipelinq-5, 7 Dec 2026, `PqTicketLogContact: Doorverbonden (Ja/Nee), Toelichting, Resultaat, running timer not on the live dialog`): Doorverbonden (Ja/Nee, "Alleen bij Telefoon"), Toelichting and Resultaat (Afgehandeld, Doorverwezen, Terugbelverzoek, Escalatie), and the clock that "loopt vanzelf zodra het formulier opent met kanaal Telefoon".

## What changes
- `ContactLogDialog` gains Doorverbonden (two radio choices, No by default, shown for the Phone channel only), Toelichting (one line) and Resultaat (a select, Handled first) between the subject and the notes, as the board lays them out.
- Resultaat writes the ticket's existing `outcome` (handled, referred, callbackRequest); the ticket schema's `outcome` enum gains `escalated` for Escalatie (ticket 1.14.0 -> 1.15.0, additive).
- Toelichting writes the ticket's `description`, as the client page's quick log writes its summary.
- Doorverbonden writes `channelMetadata.transferred` (the schema's channel-specific envelope), only for a phone call, so no empty envelope is ever written.
- The duration clock starts by itself while the channel is Phone (CnDurationField `autoStart`), with the board's sentence under it.
- The draft keeps the three new fields (`channelMetadata` joins `DRAFT_FIELDS`).

## Out of scope
The client page's quick log, the CTI disposition dialog and their outcome lists stay as they are.
