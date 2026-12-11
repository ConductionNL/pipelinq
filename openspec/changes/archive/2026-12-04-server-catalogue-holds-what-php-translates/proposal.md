# The server catalogue holds what PHP translates

## Why

Nextcloud decodes an app's whole `l10n/<lang>.json` the first time a request translates one
pipelinq string in PHP (a dashboard widget title, a notification). `en.json` was 900,999 bytes
and `nl.json` 948,712, while PHP translates a few hundred of their 10,771 keys. Decision:
FINISH-ORDER.md DECISIONS, 29 Nov 2026, "fleet backend l10n catalogue size", option (a),
"starting with dossiq and pipelinq" (dossiq: #8138, #8140). The scanner it asks for first,
`scripts/backend-l10n-keys.js` with `check:backend-l10n`, is already in.

## What changes

- The full catalogues move to `l10n/source/<lang>.json`, the only catalogue files a person
  edits; `test:l10n`, `check:schema-l10n`, `check:backend-l10n` and the tests read them there.
- `npm run l10n:build` writes `l10n/<lang>.json` beside `l10n/<lang>.js`: the server keys
  only, without entries equal to their key (PHP's `t()`/`n()` fall back to the key).
  `check:l10n-js` fails on a stale one. `l10n/<lang>.js` is unchanged.
- The scanner reads the server tree's PHP and XML; JSON (schemas, seeds) counts only for a
  file a declared dynamic site names under `json`. All six declared sites take PHP literals.
- `en.json` 900,999 -> 1,663 bytes, `nl.json` 948,712 -> 42,362. Live on Nextcloud 34.0.6,
  the first PHP `t()` of a request: nl 5.2 -> 1.1 ms, en 3.9 -> 0.05 ms, de 0.6 -> 0.06 ms;
  every server key renders the same.

Reversible: write the full source back to `l10n/<lang>.json`.
