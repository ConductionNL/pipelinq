# xwiki-settings Specification

## Purpose
The admin settings that tune pipelinq's xWiki integration. Synced from the archived
change `xwiki-integration` (2026-06-14), rewritten from the built code
(`lib/Service/SettingsService.php`, `src/views/settings/tabs/ConnectionsTab.vue`,
`lib/Service/XWikiService.php`). The archived base-URL, authentication-method and
fallback-URL settings were not built: the base URL comes from the xWiki app, and
without that app search goes through OpenRegister's xwiki integration
(see `xwiki-proxy`).

## Requirements

### Requirement: Admins set the default space and the cache TTL

pipelinq SHALL keep two xWiki settings, edited in the admin settings' Connections tab:
`xwiki_default_space` (default empty: all spaces), used by the dashboard's Knowledge
base widget, and `xwiki_cache_ttl` (seconds, default `300`), the lifetime of cached
proxy responses. A TTL of 0 or less SHALL fall back to 300.

#### Scenario: Saving the xWiki settings

@e2e exclude admin settings form round-trip covered by tests/vitest/adminSettingsLogic.spec.js and tests/vitest/adminSettingsMounted.spec.js (xwiki_* keys) and tests/Unit/Service/XWikiServiceTest.php (TTL fallback); the Connections tab has no xWiki-specific e2e.

- **GIVEN** an admin opens the Connections tab
- **WHEN** they set the default space to `Klantcontact` and the cache TTL to `600` and save
- **THEN** `xwiki_default_space` SHALL be `Klantcontact` and `xwiki_cache_ttl` `600`.

### Requirement: The xWiki base URL comes from the xWiki app

pipelinq SHALL hold no xWiki base URL of its own. The proxy SHALL read it from the
xWiki app's `SettingsManager::getBaseUrl()` when that app is installed; otherwise the
direct paths have no base URL and search goes through OpenRegister.

#### Scenario: No xWiki app installed

@e2e exclude backend source selection, not observable in the UI: tests/Unit/Service/XWikiServiceTest.php covers it.

- **GIVEN** the xWiki app is not installed
- **WHEN** the proxy status is read
- **THEN** it SHALL report `source: unconfigured`.
