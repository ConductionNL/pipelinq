# xwiki-widget Specification

## Purpose
`XWikiWidget` shows xWiki knowledge-base articles inside pipelinq: a short list of
titles with links, optionally with a search field, filtered by space and tags. The
dashboard's Knowledge base widget wraps it. Synced from the archived change
`xwiki-integration` (2026-06-14), rewritten from the built code
(`src/components/xwiki/XWikiWidget.vue`,
`src/views/dashboard/widgets/XWikiDashboardWidget.vue`).

## Requirements

### Requirement: The widget lists articles from the proxy

`XWikiWidget` SHALL take the props `space` (default empty), `tags` (default none),
`query` (default empty), `limit` (default 5), `title` (default `Knowledge base`),
`showSearch` (default false) and `bare` (default false). On mount it SHALL check the
proxy status and search the proxy in one wave, asking for `limit + 1` results, show at
most `limit` of them, and show a **View more** link (emitting `viewMore`) only when
more results exist. Typing in its search field SHALL search again after a short
debounce.

#### Scenario: Dashboard shows the knowledge-base widget

@e2e tests/e2e/xwiki-integration.spec.ts

- **GIVEN** a user opens the pipelinq dashboard
- **WHEN** the Knowledge base widget loads
- **THEN** it SHALL show a list of articles, or the unavailable message when xWiki is
  not reachable.

#### Scenario: View more appears only when there are more results

@e2e exclude list-size rule, not observable without a live xWiki holding more than five articles: tests/vitest/xwikiComponents.spec.js covers it.

- **GIVEN** the proxy returns six articles for a widget with `limit` 5
- **WHEN** the widget renders
- **THEN** it SHALL show five articles and the **View more** link.

### Requirement: The widget shows an unavailable state

When the proxy status says xWiki is not available, the widget SHALL show
`xWiki integration unavailable` instead of the list.

#### Scenario: xWiki not reachable

@e2e tests/e2e/xwiki-integration.spec.ts

- **GIVEN** the proxy status answers `available: false`
- **WHEN** the widget renders
- **THEN** it SHALL show `xWiki integration unavailable`.

### Requirement: The dashboard widget uses the default space

The dashboard's `xwiki-knowledge` widget (`XWikiDashboardWidget`) SHALL render
`XWikiWidget` bare (the dashboard draws the card), with the search field shown, a
limit of 5, and the admin's `xwiki_default_space` as its space.

#### Scenario: Default space filters the dashboard widget

@e2e exclude settings passthrough: needs a live xWiki with several spaces; tests/vitest/xwikiDashboardBare.spec.js covers the bare render.

- **GIVEN** an admin set `xwiki_default_space` to `Klantcontact`
- **WHEN** the dashboard widget searches
- **THEN** the search SHALL be limited to space `Klantcontact`.
