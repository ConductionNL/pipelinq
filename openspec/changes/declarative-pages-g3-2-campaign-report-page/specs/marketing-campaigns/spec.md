# marketing-campaigns Specification (delta)

## ADDED Requirements

### Requirement: The campaign report page is manifest config

The page `CampaignReportPage` on `/reports/campaign` SHALL be a manifest entry of type `dashboard` with no grid widgets, whose body is the one section `CampaignReportSection`. It SHALL no longer be a routed `type: "custom"` page, and the section SHALL draw no page heading of its own when it is the page body.

#### Scenario: A marketer opens the campaign report

- GIVEN a campaign with a report
- WHEN a marketer opens `/reports/campaign`
- THEN the page shows the shared header, and the body shows the campaign picker, the attribution model picker, the tiles, the channels, the attributed value and the leads, all from one report read

@e2e exclude covered by campaignReportBoard.spec.js (the manifest entry, the section registration and the missing page heading), campaignReport.spec.js and campaignReportLoading.spec.js (the body) in vitest; a Playwright scenario waits for a running stack (story 6878).

#### Scenario: The same rights check

- GIVEN a user the CRM privilege check refuses
- WHEN the page reads the report
- THEN the endpoint answers the same refusal as before

@e2e exclude covered by the campaign report controller tests in phpunit; the endpoint did not change.
