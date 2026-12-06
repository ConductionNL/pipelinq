---
kind: config
---

# Proposal: example-set-frankendesk

## Summary

La Frankendesk's board PqOrganisation shows Stadt Freiburg as a client in onboarding, owned by Inês Carvalho, with
four contact persons and four contact moments. pipelinq adds that part of the `frankendesk` example set whose cast
OpenRegister ships (openregister `lib/Settings/example-sets/frankendesk.json`).

## Scope

- `lib/Settings/example-sets/frankendesk.json`: the client Stadt Freiburg (customer number `ORG-2026-0087`, country
  DE, account owner Inês), contacts Mathilde Lefèvre (main contact), Klaus Berger, Anja Schmitt and Rolf Maier, and
  four inbound contact moments (chat, e-mail, phone) dated as offsets from the install day.
- The set joins the register membership test.

## Out of scope

The onboarding case (dossiq fragment) and installing the set in the La Frankendesk image (frankendesk PR).
