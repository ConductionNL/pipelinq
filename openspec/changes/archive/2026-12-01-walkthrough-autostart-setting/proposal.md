# Walkthrough autostart setting

## Why
A demo or story install (the KvK story) hands colleagues a seeded Pipelinq. On their first visit the
getting-started tour ("Welkom bij Pipelinq") covers the page they were sent to, so the screen does not
match its board until they dismiss it. There is no setting a seed can use to keep the tour closed.

## What changes
- A generic app setting `walkthrough_autostart` (default `true`). At `false`, a user who never saw the tour
  reads the installed app version as seen, so neither the first-visit nor a version-bump tour opens on its own.
  Nothing is written per user; the tour stays available as a replay in the user settings.
- The `kvk` example set sets `walkthrough_autostart` to `false` and marks the setup wizard answered
  (`currency`, `setup_dismissed_version`), as the Zuiddrecht set already does for the wizard.

## Impact
- `lib/Controller/PreferencesController.php` (read path of `walkthrough_seen_version` only).
- `lib/Settings/example-sets/kvk.json` (configuration).
- No change for installs without the setting, the Zuiddrecht set included.
