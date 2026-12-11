# La Frankendesk's organisation page lists Stadt Freiburg's cases

## Why
Board frankendesk/PqOrganisation shows the cases of Stadt Freiburg (2026-0401 Uitbreiding licenties, 2026-0420 Gedeelde
werkplek, and the onboarding 2026-0412) in its Zaken card. The card reads `GET /api/clients/{id}/cases`, which asks
Dossiq for the cases of the client's master entity. The frankendesk client carried no masterEntityRef, so the card was
empty.

## What changes
- Pipelinq's frankendesk example set gives client Stadt Freiburg masterEntityRef `6b766b00-0000-4000-8002-000000000087`,
  the value Dossiq's frankendesk set gives the same organisation as an `unregisteredOrganisation` row (dossiq change
  organisation-without-registry-entry), which requests those three cases.

Configuration only; no PHP or JS changes.
