# xwiki-sidebar Specification

## Purpose
`XWikiSidebarTab` gives the client detail page a **Knowledge base** sidebar tab: search
xWiki, browse the spaces seen in the results, and read an article in place. Synced
from the archived change `xwiki-integration` (2026-06-14), rewritten from the built
code (`src/components/xwiki/XWikiSidebarTab.vue`, the client page's `knowledgeBase`
sidebar tab in `src/manifest.json`). The archived text also mounted it on lead and
request pages; those pages leave `xwiki` unmounted on purpose (their
`_linkedTypesNote`).

## Requirements

### Requirement: The client page has a Knowledge base sidebar tab

The client detail page SHALL carry a sidebar tab `knowledgeBase` labelled
**Knowledge base** that renders `XWikiSidebarTab`.

#### Scenario: Client sidebar exposes the Knowledge base tab

@e2e tests/e2e/xwiki-integration.spec.ts

- **GIVEN** a user opens a client detail page
- **WHEN** they open the sidebar
- **THEN** a **Knowledge base** tab SHALL be present and render the xWiki panel or its
  unavailable message.

### Requirement: The tab searches, browses spaces and opens an article

`XWikiSidebarTab` SHALL open in **Search** mode, search the proxy on mount and again
300 ms after typing stops (props `space`, `tags`, `limit` default 10, and a context
query as its first search term). A **Spaces** mode SHALL list the distinct spaces in
the current results, or `No spaces available`, and choosing one SHALL list that
space's pages through the proxy. Choosing an article SHALL show it in place
(`XWikiArticleViewer`), reading its content from the proxy's sanitised page endpoint.
When xWiki is not available the tab SHALL show `xWiki integration unavailable`.

#### Scenario: Browse a space

@e2e exclude needs a live xWiki with spaces and pages; tests/vitest/xwikiComponents.spec.js and tests/vitest/xwikiStoreLoads.spec.js cover the mode switch and the space listing.

- **GIVEN** the search results hold articles in spaces `Klantcontact` and `Producten`
- **WHEN** the user picks **Spaces** and then `Producten`
- **THEN** the tab SHALL list the pages of space `Producten`.

#### Scenario: Read an article in the tab

@e2e exclude needs a live xWiki page; tests/vitest/xwikiStorePageStatus.spec.js covers the page load.

- **GIVEN** a search result `Paspoort aanvragen`
- **WHEN** the user opens it
- **THEN** the tab SHALL show the article's sanitised content without leaving the page.
