# Pages with a one-off widget gap are manifest config

## Why

Ruben decided on 29 Dec 2026 that every page in every Conduction app becomes manifest config over shared nextcloud-vue
page types. Two pipelinq pages stayed hand-written because the library lacked one small piece each:

- **Features & roadmap** (`/features-roadmap`) was `FeaturesRoadmapView`, a wrapper around the library's
  CnFeaturesAndRoadmapPage that only added the link to the help desk comparison and passed the curated list's groups
  from initial state. The library now draws that link (`compareUrl`, `compareLabel`) and reads the groups from the
  `features_roadmap_categories` initial state (ConductionNL/nextcloud-vue#3840).
- **Leads** (`/leads`) is `LeadListView`, which wraps CnIndexPage for the quick-filter chips, the Call first sort
  preset, the default pipeline and the overdue row accent.

## What changes

- `FeaturesRoadmap` is a `type: "roadmap"` page again, with `config.compareUrl` (English and Dutch) and
  `config.compareLabel`; `FeaturesRoadmapView` and its registry entry are deleted.
- `Leads` becomes a declared index page once the index page can express its sort preset and the rest of its config
  (follow-up in this change).

Story: ConductionNL/pipelinq#6509.
