# The weekly review page is manifest config

`WeeklyReviewPage` on `/reports/weekly-review` becomes a declared `type: "dashboard"` page (story 6880, a slice of 6512). The shared header, the documentation link and the Compose again action come from the manifest: the action is an `api-call` that posts to `/api/weekly-review/generate` and then refreshes the page.

The review itself stays one body section, `WeeklyReviewView`, registered as `kind: "section"`. It reads `GET /api/weekly-review` once, paints the week, what moved, what to try and the topic ideas, names the sources the instance holds nothing for, and shows the agent mark. It re-reads on the page refresh signal. No stat, chart or table widget expresses a narrative record, so the section is the part that is not declared.

The hand-written page chrome is gone from the view: the header, the subtitle, the buildiq edit button, the refresh button and the `regenerate` method. The client function `generateWeeklyReview` is removed with them.
