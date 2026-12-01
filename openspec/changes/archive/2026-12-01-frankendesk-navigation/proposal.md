---
kind: config
---

# Proposal: frankendesk-navigation

## Summary

Board frankendesk/Sidebar (app pipelinq) draws the bureau's Pipelinq navigation: primary button Nieuw contactmoment;
Dashboard, Mijn opvolging, Opvolging team; Relaties with Organisaties, Personen and Contactmomenten; Trajecten with
Onboardings and Verlengingen. Live La Frankendesk shows the municipal contact centre menu (Vragen en meldingen,
Afspraken, Inwoners en bedrijven). The `frankendesk` example set sets the existing app setting `manifest_delta`
(openspec change instance-manifest-delta) so the install carries the board's words. No code changes.

## Scope

- `lib/Settings/example-sets/frankendesk.json`: `appConfig` with `manifest_delta`, plus `walkthrough_autostart`,
  `currency` and `setup_dismissed_version` as the kvk and Zuiddrecht sets do.
- A unit test that reads the set's delta.

## Out of scope

- The pinned views "Organisaties in onboarding" and "Zonder contact in 30 dagen": saved views are per user.
- A lifecycle stage "onboarding" on the client schema (Onboardings lists organisations that are customers).
