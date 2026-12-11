## ADDED Requirements

### Requirement: The server catalogue holds only what PHP translates

`l10n/<lang>.json`, which Nextcloud's PHP side decodes whole, SHALL be generated from
`l10n/source/<lang>.json` (the catalogue a person edits) and SHALL hold only the keys the
server code can translate, without entries equal to their key. `l10n/<lang>.js` SHALL keep
every entry it carried before.

#### Scenario: A server string stays translated
@e2e exclude {build-time file layout; asserted in tests/vitest/backendCatalogueSlice.spec.js and by npm run check:l10n-js}

- **GIVEN** a string PHP translates, with a Dutch value in `l10n/source/nl.json`
- **WHEN** `npm run l10n:build` runs
- **THEN** `l10n/nl.json` carries that key with the Dutch value

#### Scenario: A frontend-only string leaves the server file
@e2e exclude {build-time file layout; asserted in tests/vitest/backendCatalogueSlice.spec.js}

- **GIVEN** a string only the browser translates
- **WHEN** `npm run l10n:build` runs
- **THEN** `l10n/nl.json` does not carry it and `l10n/nl.js` does

#### Scenario: A stale server file fails the gate
@e2e exclude {build-time gate; asserted by npm run check:l10n-js}

- **GIVEN** `l10n/source/nl.json` changed and `l10n/nl.json` was not regenerated
- **WHEN** `npm run check:l10n-js` runs
- **THEN** it exits 1 naming `l10n/nl.json`
