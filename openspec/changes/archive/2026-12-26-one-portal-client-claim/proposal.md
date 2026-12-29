# One portal client claim

## Why

Berichten on Mijn Conduction stays empty ("Je hebt nog geen berichten") although eleven portal
messages are seeded on the client. pipelinq's `myMessages` inbox scopes on the claim `clientRef`,
while portaliq's client link writes the client as `clientId`, and every other pipelinq portal
collection (requests, complaints, contracts, organisation, contact moments, ticket reply and
resolve) already reads `clientId`. The provider's own header names `claims.pipelinq.clientId` as
pipelinq's stable claim contract. Two names for one client means one of them always reads nothing.

## What changes

- `myMessages`, its reply action, `myQuotes`, `myQuoteLines` and the accept action scope on
  `clientId`.
- The message reply and quote accept receivers read the client from the assertion's `clientId`.
- A unit test pins that no pipelinq portal declaration scopes on `clientRef` again.
- portaliq's Zuidwaard example set gives Wilma and Ahmed `claims.pipelinq.clientId` instead of
  `claims.pipelinq.clientRef` (planninq keeps its own `planninq.clientRef`, a different namespace).

## Impact

An installed portal account that carries only `claims.pipelinq.clientRef` (the Zuidwaard example
accounts) reads no messages or quotes until the example set is installed again, or until its
client link refreshes the claims on sign-in. Demo data only; no production account uses the
customer audience's quotes or messages yet.
