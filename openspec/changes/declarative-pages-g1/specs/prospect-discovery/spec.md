# prospect-discovery Specification (delta)

## MODIFIED Requirements

### Requirement: The prospects page is manifest config

The page `Prospects` on `/prospects` SHALL be a manifest entry of type `index` over the app's own endpoint `GET /api/prospects`, one row per scored company, keyed on its KVK number. `ProspectsView` SHALL no longer be a routed `type: "custom"` page. The lenses SHALL be quick filters that reach the endpoint as its `lens` parameter, and the score band SHALL be the endpoint's own `scoreBand` field.

#### Scenario: A user opens the page

- GIVEN the ideal customer profile is set and the KVK register returns companies
- WHEN a user opens `/prospects`
- THEN the page lists every prospect, highest fit score first, with its score, fit band, company, industry, employees, location and KVK number

#### Scenario: A lens narrows the list

- GIVEN the list shows every prospect
- WHEN the user chooses the Good fit lens
- THEN the page asks `GET /api/prospects?lens=good-fit` and lists only the prospects above a fit score of 70, with the count recounted

#### Scenario: A prospect is added as a client

- GIVEN a row for a company that is not yet a client
- WHEN the user confirms Add as client
- THEN the page calls `POST /api/prospects/{kvk}/client`, the company becomes an organisation in Relations and it leaves the list

#### Scenario: A company abroad

- GIVEN the Prospects page
- WHEN the user chooses Look up a company abroad
- THEN the page opens `/prospects/abroad`, which keeps its own lookup component
