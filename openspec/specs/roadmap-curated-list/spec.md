# roadmap-curated-list Specification

## Purpose
The Features and roadmap page shows what a user gets, not how the app is built: a curated list of features in five categories, each marked available, beta or planned, with its title and summary in the reader's language and a link to the spec it is built from. The list lives in pipelinq as a versioned config file; the raw spec list is only the fallback.

## Requirements

### Requirement: The page reads the curated feature list

The Features & roadmap page SHALL show the features of `lib/Settings/roadmap.json`, in its order, grouped by its
categories, each with its status and its title and summary in the reader's language, and linked to its spec when it
names one. Only when that file is absent SHALL the page fall back to the `status: done` specs.

#### Scenario: Board PqRoadmap
@e2e exclude covered by roadmapCuratedList.spec.js::lists 36 features whose statuses count 19 available, 3 beta and 14 planned, and roadmapCuratedList.spec.js::names every group in English and Dutch (vitest): the list the page reads holds 36 features in the five groups with the Dutch captions, and its statuses count 19, 3 and 14, which are the filter counts the library page prints; drawing them is the library's CnFeaturesRoadmapPage, tested in nextcloud-vue.

@e2e exclude covered by RoadmapFeatureCatalogTest::testCuratedListIsTheBoards and testCuratedListFilterCountsAndGrouping (phpunit): the curated file gives 36 features in the five categories in board order, each category in one block, and the status counts read 19 available, 3 beta and 14 planned; changing a count in the test fails it. The Dutch rendering of the filter labels is the page's own and not asserted here.

- **WHEN** a Dutch reader opens Functies en roadmap
- **THEN** the page shows 36 features in Basis-CRM, Klantcontact en overheid, Analyse en inzicht, Automatisering en
  organisatie and Infrastructuur
- **AND** the filter counts read Alle 36, Beschikbaar 19, Beta 3, Gepland 14
