# An install's own manifest delta

## Why
Pipelinq's simple structure profile speaks to a municipal contact centre: "Inwoners en bedrijven", "Organisaties",
"Afspraken", "Gemeenten". The KvK story runs the same bundle for a register's KCC and needs its own words
(Mijn verzoeken, Wachtrij KCC, Verzoeken, Personen, Ondernemingen) without a fork and without Buildiq, which the
KvK stack does not install. A seed can only write app settings.

## What changes
- A generic app setting `manifest_delta`: a keyed structural delta in the format Buildiq writes (`mergeManifestDelta`).
  `DashboardController::page()` carries it as initial state (empty map for no setting, broken JSON or a list); the
  bundle merges it over the built manifest at boot, before Buildiq's persisted override, which still wins.
- The `kvk` example set sets it: menu labels, the person/organisation split of Relaties, no Afspraken and no Gemeenten,
  and the Relaties and Verzoeken page titles.

## Impact
- `lib/Controller/DashboardController.php`, `src/services/instanceDelta.js`, `src/main.js`, `lib/Settings/example-sets/kvk.json`.
- No change without the setting (Zuiddrecht included).
