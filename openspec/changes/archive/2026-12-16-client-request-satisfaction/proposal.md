# Client request satisfaction

## Why

Board conduction/PtTickets "Deze maand" shows "Tevredenheid 4,8". pipelinq
collects satisfaction surveys (surveyResponse.averageRating, 1 to 5, linked to
the ticket by `linkedEntityId`), but the rating lives on the response, which
the client portal does not read.

## What changes

- A ticket keeps `satisfaction`: the `averageRating` of the latest survey
  response about it, written by `TicketSatisfactionListener` (deferred after the
  response's save). Only the number: no answers, NPS score, verbatim or contact.
- `clientRequests` projects `satisfaction`, so the portal can average it.
