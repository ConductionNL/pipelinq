---
kind: code
depends_on: []
---

# Proposal: estimation-scales-admin

Board PqAdmin draws a **Schattingsschalen** section on the Algemeen tab: "Waarmee een project of taak wordt geschat. Per scope is precies één set actief.", a table of sets (Scope, Set, Waarden, Status, Activeren/Uitzetten), Set toevoegen, and the refusal "Per scope is één set actief. Zet Fibonacci eerst uit om T-shirt voor projecten te activeren." `project-portfolio` REQ-PRJ-004 requires the scale to be administered with one active set per scope; the `estimationScale` schema and `ProgrammeEstimationService::mayActivate()` exist, but no screen or route writes a scale. The live-pipelinq-5 pixel pass (7 Dec) lists it under Open: "PqAdmin Algemeen ... Schattingsschalen ... none is built".

## What changes

1. **Admin routes** `GET/POST /api/settings/estimation-scales` and `PUT /api/settings/estimation-scales/{id}/active`, administrators only. Switching on goes through `mayActivate()`; a refusal answers 409 with the name of the set in the way.
2. **A new set starts not active**: adding never changes which set is in use. Values are comma-separated; a numeric value weighs its number, any other its position.
3. **Schattingsschalen on Algemeen** (board PqAdmin), placed after the accessibility card and before Feestdagenkalender as the board orders them.

## Out of scope

Editing or deleting a set (the board draws neither); a scope picker over org units (scope stays the free string the schema declares; `instance` reads "Hele omgeving").

## Rollback

Revert the PR; stored scales stay in OpenRegister untouched.
