# Proposal: example-set-wizard-step

## Summary

The setup wizard's example-data step offers the OpenRegister example sets
Pipelinq ships (`lib/Settings/example-sets/*.json`: conduction, frankendesk,
kvk, voorbeeldzaken, zuiddrecht, zuidwaard) next to its own seed. A card's Load
button installs the set through OpenRegister's example-set installer, the same
write path as `occ openregister:example-set:install <set>`.

## Motivation

Example sets load only from occ today. Ruben (14 Dec 2026): every app should
work like decidiq, whose wizard asks which example set to load. Together with
nextcloud-vue's "Run the setup wizard again" (nextcloud-vue#3573) an admin can
load demo data from the browser.

## What changes

- `ExampleSetLoaderInterface` + `ExampleSetLoader`: list the shipped sets
  (read from disk), load one through OpenRegister's catalogue and installer,
  called in-process by class name. When OpenRegister offers an example-set
  service interface (lane env-example-sets-or-api), only the loader changes.
- Installs are serialised with Nextcloud's `ILockingProvider`: two at once
  would erase each other's record.
- `SetupController`: `status().datasets` lists None, the own seed, then the
  sets. `load-demo-data` with a set id loads it; the pick is recorded only
  after a successful load. A refused set writes nothing and says why.
- Passwords of accounts the set made come back once in the response and are
  stored nowhere.
- A fresh install loads nothing: no set is preselected.

## Affected projects

- [x] `pipelinq`: SetupController, new loader, DI binding, tests.
