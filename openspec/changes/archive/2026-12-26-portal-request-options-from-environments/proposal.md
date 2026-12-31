# Proposal: portal-request-options-from-environments

## Why

Ruben's review of Mijn Conduction (22 Dec 2026, item 4): on a bug, storing, vraag or aanvraag the client picks the environment it is about from their own environments, and the app from the apps of that environment. The request form (portal-request-types) asked for the environment as free text and offered a fixed app list.

## What changes

- The client `createRequest` action's `environment` field declares `optionsFrom` on stackiq `clientEnvironments` (value `id`, label `host`). portaliq reads that collection scoped to the signed-in client (portaliq#4996), so a client is only offered, and can only submit, their own environments.
- `affectedApp` declares `optionsFrom` on the same collection with `list: apps` and `dependsOn: environment` (value and label `name`), then Anders and N.v.t.
- The static app list stays as the fallback: portaliq drops `optionsFrom` when the collection is not offered, and the field keeps the static options.

## Not in this change

- Anders and N.v.t. on `environment`: the ticket's `environment` is a uuid reference to a stackiq object (ticket-relations fragment), so it takes no escape values. A client whose environment is not listed leaves the field empty.
- `appToInstall`: an app the client does not have yet is not on any environment, so it keeps the static list.
- No register or schema change.
