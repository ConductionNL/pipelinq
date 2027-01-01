## MODIFIED Requirements

### Requirement: A user can undo their own bulk change (REQ-CBE-002)

The Bulk changes page SHALL be a declared manifest page over the app endpoint `GET /api/bulk-changes`, listing the signed-in user's own bulk changes to clients and contacts, newest first, without reversal jobs. Undo SHALL be offered on a row only while the job is completed, reversible, not yet undone and inside its undo window; past the window the date stays visible. Undo SHALL first show what it would change without creating a job, then ask for a reason, and only the commit SHALL reverse the job. A job the caller did not start SHALL read as not found.

#### Scenario: The page lists only the caller's client and contact changes
@e2e exclude covered by BulkChangesControllerTest::testListsOnlyTheCallersClientAndContactJobs (phpunit).

- **GIVEN** bulk jobs on clients, contacts and another schema, some of them reversals
- **WHEN** the caller opens Bulk changes
- **THEN** only their client and contact jobs are listed, newest first, with the fields changed, the record count and the undo window

#### Scenario: Undo previews before it commits
@e2e exclude covers the endpoint half only: BulkChangesControllerTest::testPreviewSaysWhatTheUndoWouldChange and ::testUndoReversesThenCommitsWithTheReason (phpunit). The dialog is rendered by nextcloud-vue 2.313.0-dev.50 from the action's `preview` and `reason` keys; a Playwright scenario for it waits for a running stack (story 6510).

- **GIVEN** a completed, reversible job inside its window
- **WHEN** the caller chooses Undo
- **THEN** the dialog shows the fields and record count, asks for a reason, and only its Undo button reverses and commits the job

#### Scenario: Undo is not offered past the window or to another user
@e2e exclude covered by BulkJobRowsTest and BulkChangesControllerTest::testPreviewOfAnotherUsersJobIsNotFound / ::testUndoOfAJobPastItsWindowCommitsNothing (phpunit).

- **GIVEN** a job past its undo window, or one another user started
- **WHEN** the caller asks for its undo
- **THEN** a job past its window answers 409 and the row offers no Undo, and another user's job answers 404
