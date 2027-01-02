# The lead pipeline screen reads the engine

## Why
The change `lead-pipeline-report-template` ships the lead pipeline report as the engine template `lead-pipeline` and proves its figures against the old code. The screen, the route `/api/rapportage/pipeline-stats` and the classes behind it (`RapportageController`, `RapportageService`, `RapportageServiceInterface`) still compute the same figures in the app. Two report paths mean two places to fix, and the old path has no exports or schedules (story ConductionNL/pipelinq#6890, split from ConductionNL/pipelinq#5658).

## What changes
- The lead analytics section renders the template through OpenRegister (`POST /apps/openregister/api/reports/generate`, `format: json`) and reads the engine document into the shapes its four widgets draw (`src/components/rapportage/leadPipelineReport.js`).
- Exports and schedules of these figures are the engine's own, for the same template.
- The route `/api/rapportage/pipeline-stats`, `RapportageController`, `RapportageService`, its interface and their tests are removed.

## Differences the reader sees
The differences the template change names (the weighted value reads the qualification score only, a lead without a stage gets its own group, a render always has a period) now show on the screen. The win/loss range selector narrows the same figures as before: the source table and the win/loss figures date on `_created`, while the stage values and the aging buckets have no date window (`dateField: none`), so the funnel and the aging donut ignore the range, as they did. The aging donut counts leads per bucket; the engine's histogram carries no value per bucket, so the bucket value shows 0 until the engine can sum a metric per bucket.

## Out of scope
The other Rapportage sections (KPIs, channels, agents, SLA, contact moments). They read their own routes.

Story: ConductionNL/pipelinq#6890
