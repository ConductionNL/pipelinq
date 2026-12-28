# Proposal: the core CRM Dutch terms in the spec follow the catalogue

## Why

The spec fixed "Contacts" as "Contactpersonen" and "Pipeline" as "Pipeline", while the Dutch catalogue and the drawn boards read "Contacten" and "Pijplijn". Whoever wrote or tested the interface had to guess which was right.

## What changes

The catalogue stays and the spec follows it: "Contacts" is "Contacten" (the singular "Contactpersoon" stays) and "Pipeline" is "Pijplijn". A vitest reads all 20 pairs from `l10n/source/nl.json`, so a drift fails a test.
