# The campaign report page is manifest config

`CampaignReportPage` on `/reports/campaign` becomes a declared `type: "dashboard"` page (story 6878, a slice of 6512). The shared header and the documentation link come from the manifest. The report is its one body section, `CampaignReportSection`, registered as `kind: "section"`: the campaign picker, the attribution model picker, the tiles, the per-channel table, the attributed value and the leads, read from one `GET /api/campaigns/{id}/report`.

The section no longer draws a page heading of its own when it is the page body; the manifest title is the heading. As a section of one campaign's page (with a `campaignId`) it keeps its own heading, as before. The routed `CampaignReportView` entry in the registry is removed; the component stays as the section.

## Not done yet

The story's target is the campaign select as a page filter and the funnel and channel parts as shared widgets reading one shared `endpointSource`. That needs `@conduction/nextcloud-vue` at a release carrying nextcloud-vue#3767 (pipelinq pins 2.313.0-dev.86, the dev tag is at 2.313.0-dev.96) and splitting the 774-line view; it is the next slice of this story.
