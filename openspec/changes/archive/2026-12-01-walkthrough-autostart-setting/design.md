# Design

The shell reads the seen version from `GET /api/preferences/walkthrough_seen_version`, and the page preloads
the same answer through `DashboardController::walkthroughPreferences()`, which calls the same controller method.
So one branch in `PreferencesController::getPreference()` covers both paths: when the stored value is empty,
the key is the walkthrough key and `walkthrough_autostart` is `false`, the answer is the installed app version.

Why the installed version and not a marker: nextcloud-vue compares the seen version with the app version for the
version-bump trigger and with each step's `sinceVersion`; the installed version satisfies both, so no tour opens.
A user-initiated replay ignores the seen version, so the replay keeps working.

Why a read-time answer and not a seed write per user: users who first sign in after the seed (new colleagues)
are covered too, and switching the setting back restores the first visit for everyone who never closed the tour.

The setting is generic (named for what it does) and lives in app config, which an example set's `appConfig` writes.
