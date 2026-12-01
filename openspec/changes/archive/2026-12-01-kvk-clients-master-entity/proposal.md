# KvK clients carry the shared master entity

## Why
The company page reads a client's cases from Dossiq by master entity (`GET /api/clients/{id}/cases`, Dossiq's
CaseLeafProvider). The `kvk` example set gives its clients no `masterEntityRef`, so every company shows
"Alle 0 zaken" (board PqCompany draws four cases for Groenwerk Van Dijk B.V.).

## What changes
- Each `kvk` client gets a deterministic `masterEntityRef`: `6b766b00-0000-4000-8000-0000<KVK number>` for a company,
  `6b766b00-0000-4000-8001-0000000000nn` for a person (fenna 01, tim 02, sem 03). Dossiq's `kvk` set gives its
  `kvkCompany` and `brpPerson` parties the same refs (a Dossiq PR), as the Zuiddrecht sets already do.
- Configuration only; no code changes.
