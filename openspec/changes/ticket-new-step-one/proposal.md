# The first step of a new ticket asks what board PtTicketNew asks

## Why

Story ConductionNL/portaliq#5310 compares the new-ticket form on mijn.conduction.nl with board
conduction/PtTicketNew. The head, stepper, buttons and aside already match (portaliq#5665,
pipelinq#6250). Step 1 still asks in pipelinq's own words: "Soort verzoek", "Omgeving" and "App",
where the board asks "Soort ticket", "Waar gebeurde het?" and "In welke app?". The board's
environment chips also end with Anders and N.v.t., like every other choice list, but the
environment offered none, because the ticket stored it as a uuid only.

## What changes

- `requestType`, `environment` and `affectedApp` carry the board's labels.
- `environment` declares Anders and N.v.t. as extra options after the client's own environments.
- The ticket's `environment` accepts a stackiq object id or `anders` / `nvt` (a pattern instead of
  `format: uuid`); the ticket schema goes to 1.35.0.
- `TicketRelationsListener` reads no environment for `anders` or `nvt`, so no relation is written.

- The four types are offered as cards with the board's labels and a line each (portaliq#5697
  keeps a static option's `description`).
- `description` declares a `labelWhen` "Wat ging er mis?" for a bug or an outage
  (portaliq#5695 adds `labelWhen`; a portal without it drops the key and keeps "Omschrijving").
