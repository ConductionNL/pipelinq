---
kind: code
depends_on: []
---

# Proposal: request-term-note

Board PqNewRequest says under the form: "De termijn volgt uit de soort: een verzoek wordt binnen 2 werkdagen beantwoord, dus uiterlijk 9 oktober. Het gesprek wordt ook als contactmoment bij dit verzoek opgeslagen." New request says it only in general ("The deadline follows from the kind of ticket and its service level."). The live-pipelinq-5 pixel pass (7 Dec) lists it under Open: "PqNewRequest: ... deadline note generic instead of 'binnen 2 werkdagen, dus uiterlijk 9 oktober ... bij dit verzoek'"; a helper skipped it because it needs a PHP endpoint.

## What changes

1. **`GET /api/sla/term?type=<kind>`** (CRM staff only): the SLA policy a new ticket of the kind would match now, through the engine's own resolution and deadline computation, and its answer target (resolution first, then first response, then acknowledgement) with the due instant; `term: null` when the kind is not tracked by policy (only a request is; a complaint's term follows its category or the law) or no policy matches.
2. **New request names the term**: the note under the form reads "The term follows from the kind: a request is answered within 2 working days, so by 9 October." (working days on a business calendar), read again when the kind changes. Without a term it keeps the general sentence.

## Rollback

Revert the PR; New request says the general sentence again.
