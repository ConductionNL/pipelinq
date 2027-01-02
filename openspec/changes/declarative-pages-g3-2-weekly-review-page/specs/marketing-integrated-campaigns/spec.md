# marketing-integrated-campaigns Specification (delta)

## ADDED Requirements

### Requirement: The weekly review page is manifest config

The page `WeeklyReviewPage` on `/reports/weekly-review` SHALL be a manifest entry of type `dashboard` with no grid widgets. Its header action Compose again SHALL be an `api-call` that posts to `/api/weekly-review/generate` and refreshes the page. Its body SHALL be the one section `WeeklyReviewView`, which reads `GET /api/weekly-review` and reads it again on the page refresh signal. `WeeklyReviewView` SHALL no longer be a routed `type: "custom"` page and SHALL draw no page header of its own.

#### Scenario: A marketer opens the page

- GIVEN a composed review for last week
- WHEN a marketer opens `/reports/weekly-review`
- THEN the page shows the shared header with Compose again, and the body shows the week, what moved, what to try, the topic ideas and the sources that hold nothing

@e2e exclude covered by weeklyReviewBoard.spec.js (the manifest entry and the section registration) and weeklyReviewRendered.spec.js (the body) in vitest; a Playwright scenario waits for a running stack (story 6880).

#### Scenario: Compose again

- GIVEN the page is open
- WHEN the marketer chooses Compose again
- THEN the page posts to `/api/weekly-review/generate`, refreshes, and the body shows the review that was just composed

@e2e exclude covered by weeklyReviewBoard.spec.js (the action's declaration), weeklyReviewLoading.spec.js and weeklyReviewStates.spec.js (the body reads again on the refresh signal and clears an earlier error), and WeeklyReviewControllerTest (the generate endpoint) in phpunit.

#### Scenario: The same rights check

- GIVEN a user the CRM privilege check refuses
- WHEN the page reads or composes the review
- THEN the endpoints answer the same refusal as before

@e2e exclude covered by WeeklyReviewControllerTest and CrmPrivilegeRefusalGoldenTest (phpunit); the endpoints did not change.
