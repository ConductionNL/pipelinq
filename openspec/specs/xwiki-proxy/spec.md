# xwiki-proxy Specification

## Purpose
Pipelinq searches xWiki through OpenRegister's routed xWiki source, so the app holds no direct xWiki URL. When that source is not usable, the proxy falls back to the legacy direct search.

## Requirements
### Requirement: xWiki search prefers OpenRegister with legacy fallback

The xWiki proxy search MUST prefer OpenRegister's OpenConnector-routed xWiki
search endpoint (`GET /apps/openregister/api/integrations/xwiki/search`,
ADR-022) so the consuming app does not hold a direct xWiki URL. When the OR
`xwiki` source is not usable — OR responds with a 503 (dormant source /
upstream down) or OpenRegister is absent — the proxy MUST fall back to the
existing direct path (the `OCA\Xwiki` `SettingsManager` base URL, else the
admin-configured `xwiki_direct_url`), so envs already configured for xWiki keep
working unchanged. The result envelope (`results`, `total`, `limit`, `offset`)
and the space/tags client-side filter MUST be identical regardless of which path
produced the rows.

**Feature tier**: V1

#### Scenario: OR endpoint returns results
@e2e exclude transport-leg choice, not observable in the UI: XWikiServiceTest::testSearchPrefersOpenRegisterOnSuccess proves the OR leg was taken by leaving the direct URL empty, and asserts the mapped {id,title,space,url,tags} shape. tests/e2e/xwiki-integration.spec.ts renders the widget but cannot distinguish which leg served it.

- GIVEN the OpenRegister `xwiki` source is configured and enabled
- WHEN the proxy receives `GET /api/xwiki/search?q=paspoort`
- THEN the proxy MUST call `GET /apps/openregister/api/integrations/xwiki/search?q=paspoort` server-side
- AND on HTTP 200 map each OR row to the widget shape `{id, title, space, modified, url, tags}`
- AND return `{results, total, limit, offset}` without contacting xWiki directly

#### Scenario: OR source dormant or down falls back to the direct path
@e2e exclude transport-leg choice, not observable in the UI: XWikiServiceTest::testSearchFallsBackToDirectPathWhenOrUnavailable and ::testSearchFallsBackOnNon200 assert the fallback BRANCH is taken. NOT asserted anywhere: that a CONFIGURED direct URL is then queried at /rest/wikis/query — that is an unwritten PHPUnit case, not an e2e gap.

- GIVEN the OpenRegister `xwiki` source is dormant (returns 503) and a direct xWiki URL is configured
- WHEN the proxy receives `GET /api/xwiki/search?q=paspoort`
- THEN the proxy MUST fall back to the legacy direct path (`SettingsManager` / `xwiki_direct_url`)
- AND query xWiki's `/rest/wikis/query` exactly as before the re-point
- AND return the same `{results, total, limit, offset}` envelope

#### Scenario: Neither OR nor a direct URL is available
@e2e exclude unconfigured-service behaviour: XWikiServiceTest::testSearchUnconfiguredReturnsEmpty asserts the empty envelope, total=0, limit preserved and no fatal. An empty widget in the browser cannot distinguish "unconfigured" from "no results".

- GIVEN OpenRegister returns 503 (or is absent) AND no direct xWiki URL is configured
- WHEN the proxy receives `GET /api/xwiki/search?q=paspoort`
- THEN the proxy MUST return `{results: [], total: 0, limit, offset}` with HTTP 200
- AND MUST NOT surface a fatal error or the upstream 503 to the consumer

#### Scenario: Space filter applies to OR-sourced results
@e2e exclude server-side filter over an OR-sourced list: XWikiServiceTest::testSearchViaOpenRegisterAppliesSpaceFilter seeds two rows across Kennisbank/Other and asserts exactly one survives. The rendered widget shows the post-filter list either way.

- GIVEN the OpenRegister `xwiki` source returns pages across spaces "Kennisbank" and "Other"
- WHEN the proxy receives `GET /api/xwiki/search?q=klacht&space=Kennisbank`
- THEN the proxy MUST return only results whose `space` equals "Kennisbank"

### Requirement: The proxy lists the pages of a space

`GET /api/xwiki/pages?space=&limit=&offset=` SHALL return the pages of one xWiki space
from the xWiki REST API (`/rest/wikis/xwiki/spaces/<space>/pages`) as
`{results, total, limit, offset}`. `limit` SHALL be clamped to 1..100 and `offset` to
0 or more. Without a configured xWiki base URL, or without a space, the envelope SHALL
be empty rather than an error. Synced from the archived change `xwiki-integration`
(built in `XWikiController::pages` / `XWikiService::getPages`).

#### Scenario: Pages of a space are listed

@e2e exclude backend proxy contract, no page of its own: tests/Unit/Controller/XWikiControllerTest.php and tests/Unit/Service/XWikiServiceTest.php (with the XWikiSearchGolden and XWikiPageStatusGolden fixtures) cover it; the pages that consume it are covered by tests/e2e/xwiki-integration.spec.ts.

- **GIVEN** the xWiki app provides a base URL
- **WHEN** a user calls `GET /api/xwiki/pages?space=Klantcontact&limit=10`
- **THEN** the proxy SHALL return the page summaries of space `Klantcontact`
- **AND** the envelope SHALL carry `limit` 10 and `offset` 0.

#### Scenario: No space or no base URL gives an empty list

@e2e exclude backend proxy contract, no page of its own: tests/Unit/Controller/XWikiControllerTest.php and tests/Unit/Service/XWikiServiceTest.php (with the XWikiSearchGolden and XWikiPageStatusGolden fixtures) cover it; the pages that consume it are covered by tests/e2e/xwiki-integration.spec.ts.

- **GIVEN** no xWiki base URL is available, or the request names no space
- **WHEN** a user calls `GET /api/xwiki/pages`
- **THEN** the proxy SHALL return `{results: [], total: 0}` with HTTP 200.

### Requirement: The proxy returns one page's content, sanitised

`GET /api/xwiki/page/{wiki}/{page}` SHALL return `{id, title, content, url, modified,
space}` for one page, `wiki` defaulting to `xwiki`. The page's rendered HTML SHALL be
sanitised before it is returned: `<script>` and `<style>` elements, `on*` event
handler attributes and `javascript:` URLs in `href`/`src` are removed. The controller
SHALL sanitise the content again before responding. Synced from the archived change
`xwiki-integration`.

#### Scenario: Script and event handlers are stripped

@e2e exclude backend proxy contract, no page of its own: tests/Unit/Controller/XWikiControllerTest.php and tests/Unit/Service/XWikiServiceTest.php (with the XWikiSearchGolden and XWikiPageStatusGolden fixtures) cover it; the pages that consume it are covered by tests/e2e/xwiki-integration.spec.ts.

- **GIVEN** an xWiki page whose content holds `<script>`, an `onclick` attribute and a
  `javascript:` link
- **WHEN** the page is fetched through the proxy
- **THEN** the returned `content` SHALL hold none of them
- **AND** the `javascript:` link SHALL be replaced by `#`.

### Requirement: The proxy reports xWiki availability

`GET /api/xwiki/status` SHALL return `{available, version, baseUrl, source}`. With no
base URL `available` SHALL be false and `source` `unconfigured`; otherwise the proxy
SHALL probe `<base>/rest` (short timeout), read the version from it, and report
`source` `xwiki-app` when the base URL came from the xWiki app's `SettingsManager`.
The xWiki base URL SHALL come only from the xWiki app; pipelinq SHALL hold no typed
fallback URL. Synced from the archived change `xwiki-integration`, without its
per-user token authentication and its admin base-URL setting, which were not built.

#### Scenario: Unconfigured xWiki reports unavailable

@e2e exclude backend proxy contract, no page of its own: tests/Unit/Controller/XWikiControllerTest.php and tests/Unit/Service/XWikiServiceTest.php (with the XWikiSearchGolden and XWikiPageStatusGolden fixtures) cover it; the pages that consume it are covered by tests/e2e/xwiki-integration.spec.ts.

- **GIVEN** the xWiki app is not installed
- **WHEN** a user calls `GET /api/xwiki/status`
- **THEN** the response SHALL be `available: false`, `source: unconfigured`.

### Requirement: Proxy responses are cached for the configured TTL

Search, page-list and page responses SHALL be cached in the distributed cache, keyed on
their parameters, for `xwiki_cache_ttl` seconds (admin setting, default 300; a value
of 0 or less falls back to 300). Synced from the archived change `xwiki-integration`.

#### Scenario: A repeated search is served from the cache

@e2e exclude backend proxy contract, no page of its own: tests/Unit/Controller/XWikiControllerTest.php and tests/Unit/Service/XWikiServiceTest.php (with the XWikiSearchGolden and XWikiPageStatusGolden fixtures) cover it; the pages that consume it are covered by tests/e2e/xwiki-integration.spec.ts.

- **GIVEN** a search for `paspoort` was answered less than `xwiki_cache_ttl` seconds ago
- **WHEN** the same search is made again
- **THEN** the proxy SHALL answer from the cache without contacting xWiki.

### Requirement: A failing proxy call answers with an empty envelope

When a proxy call fails, the controller SHALL log a warning and answer HTTP 200 with an
empty payload carrying `error: "unavailable"` (search and pages: an empty result
envelope; page: empty fields; status: `available: false`, `source: error`), so a
widget shows its unavailable state instead of an error. Synced from the archived
change `xwiki-integration`.

#### Scenario: xWiki down gives the unavailable envelope

@e2e exclude backend proxy contract, no page of its own: tests/Unit/Controller/XWikiControllerTest.php and tests/Unit/Service/XWikiServiceTest.php (with the XWikiSearchGolden and XWikiPageStatusGolden fixtures) cover it; the pages that consume it are covered by tests/e2e/xwiki-integration.spec.ts.

- **GIVEN** the xWiki server does not answer
- **WHEN** a user calls `GET /api/xwiki/search?q=paspoort`
- **THEN** the response SHALL be HTTP 200 with `results: []` and `error: "unavailable"`.
