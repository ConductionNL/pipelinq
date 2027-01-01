# marketing-keyword-intelligence Specification (delta)

## ADDED Requirements

### Requirement: The keyword proposals are a section of Search insight

The keyword proposals (position buckets, striking distance, cannibalisation and content gaps, with the confirmation that turns one into a keyword target) SHALL be shown as the Keywords section of the Search insight page (`SearchQueries`, `/marketing/search-queries`). `KeywordIntelligenceView` SHALL no longer be a routed `type: "custom"` page, and no menu entry SHALL point at a separate Keywords page.

#### Scenario: The Keywords section is on Search insight
- GIVEN the manifest and its fragments
- WHEN the app builds its routes and menu
- THEN no page `KeywordIntelligence` is declared, no menu entry or module link routes to it, and Search insight mounts the keyword proposals in its Keywords section
- @e2e tests/e2e/spec-coverage/marketing-search-intelligence.spec.ts ("the Keywords section of Search insight is reachable and says why it is empty"); also tests/vitest/keywordsOnSearchInsight.spec.js

#### Scenario: An old Keywords link still lands
- GIVEN a bookmark to `/marketing/keywords`
- WHEN the user opens it
- THEN the app opens Search insight, where the Keywords section shows the proposals
- @e2e exclude: a router redirect with no page of its own; asserted in tests/vitest/keywordsOnSearchInsight.spec.js

#### Scenario: Confirming a proposal still works from the section
- GIVEN a striking-distance, cannibalisation or content-gap proposal in the Keywords section
- WHEN the marketer confirms it
- THEN the same confirmation as before creates the keyword target, with the same rights check
- @e2e exclude: the section is the same component as before, embedded; its confirmation is covered by tests/vitest/keywordIntelligenceProposals.spec.js
