# client-retention Specification (delta)

## MODIFIED Requirements

### Requirement: The retention review page is manifest config

The page `RetentionReview` on `/retention-review` SHALL be a manifest entry of type `index` over the app's own endpoint `GET /api/retention-review`, with one row per OpenRegister destruction list that holds a client or a contact person. `RetentionReviewView` SHALL no longer be a routed `type: "custom"` page.

#### Scenario: An archivist opens the page

- GIVEN OpenRegister holds a destruction list with two clients and a contact person
- WHEN an archivist opens `/retention-review`
- THEN the page shows one row with the list's date, status, the number of clients and contact persons, and the tickets and leads that still point at its clients

#### Scenario: A list waits for a decision

- GIVEN a list in status `in_review` or `awaiting_second_approval`
- WHEN the page shows its row
- THEN the row offers Approve and Reject, and a list in any other status offers neither

#### Scenario: Reject asks for a reason

- GIVEN the Reject action on a row
- WHEN the archivist chooses it
- THEN the page asks for a reason and then calls OpenRegister's `POST /api/archival/destruction-lists/{id}/reject` with it

#### Scenario: A caller who is not an archivist

- GIVEN a user who is neither an archivist nor an administrator
- WHEN the page asks for the lists
- THEN the endpoint answers 403 and the page shows no rows

#### Scenario: No register for destruction lists

- GIVEN OpenRegister has no register for destruction lists
- WHEN the page loads
- THEN the endpoint answers an empty list flagged `configured: false`
