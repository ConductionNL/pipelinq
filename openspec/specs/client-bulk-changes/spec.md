# client-bulk-changes Specification

## Purpose

A user changes one field on many clients or contacts at once, sees the effect
before it is written, and can undo it while OpenRegister's reversal window is
open. From pipelinq matrix rows `bulk-edit` and `clients-undo-bulk-change`.

## Requirements

### Requirement: Clients and contacts can be changed in bulk (REQ-CBE-001)

The Clients and Contacts lists SHALL let a user select records and choose
Change a field. The system SHALL write the change through an OpenRegister bulk
job with action `openregister:set-properties`, and SHALL NOT write any record
before the user confirms the preview.

#### Scenario: A sales manager moves fifty clients to a new industry
@e2e exclude covered by tests/vitest/bulkChangeFieldModal.spec.js 'resolves the scope, creates a previewed job and commits nothing' (vitest): Preview of Industry = Healthcare creates a previewed set-properties job over the selection and commits nothing; tests/vitest/bulkChangeFieldModalMounted.spec.js 'shows the counts after Preview and commits on Confirm' asserts the count badge and that Confirm commits the job and refreshes the list (three and two records in the tests, fifty in the spec)

- GIVEN a sales manager on the Clients list with fifty clients filtered and selected
- WHEN they choose Change a field, pick Industry, type Healthcare and press Preview
- THEN the dialog says 50 records will change and nothing in the list has changed yet
- AND after they press Confirm, the Industry column shows Healthcare on all fifty

#### Scenario: Records that already carry the value are skipped
@e2e exclude covered by tests/vitest/bulkChangeFieldModalMounted.spec.js 'shows the counts after Preview and commits on Confirm' (vitest): a preview with applied 1 and skipped 1 shows '1 record will change' and '1 already has this value' (the spec's numbers are 3 and 2)

- GIVEN five selected contacts, two of which already have role Buyer
- WHEN a user previews setting role to Buyer
- THEN the dialog says 3 records will change and 2 already have this value

#### Scenario: A refused bulk change writes nothing
@e2e exclude covered by tests/vitest/bulkChangeFieldModal.spec.js "shows OpenRegister's refusal reason and writes nothing" (vitest): OpenRegister's selection-too-large refusal is shown as the reason and no previewed job is kept, so nothing can be committed; bulkChangeFieldModalMounted 'shows a refusal in a note and offers Preview again' asserts the note and that no Confirm is offered

- GIVEN a selection larger than OpenRegister's bulk ceiling
- WHEN a user presses Preview
- THEN the dialog shows OpenRegister's refusal reason
- AND no client is changed

### Requirement: A user can undo their own bulk change (REQ-CBE-002)

The system SHALL list a user's own bulk changes on clients and contacts on a
Bulk changes page. While a change is inside OpenRegister's reversal window, the
page SHALL offer Undo, which previews the reversal and writes the prior values
back only on confirmation. After the window the page SHALL show until when it
could be undone and SHALL NOT offer Undo.

#### Scenario: A sales manager undoes a mistaken change the next day
@e2e exclude covers the endpoint half only: BulkChangesControllerTest::testUndoReversesThenCommitsWithTheReason and ::testPreviewSaysWhatTheUndoWouldChange (phpunit) show that the preview changes nothing and that only the commit reverses the job and commits it with the reason. The dialog itself (preview text, reason field, commit button) is rendered by nextcloud-vue 2.313.0-dev.50 from the action's `preview` and `reason` keys (CnActionButtons `loadApiCallPreview`, actionsDispatcher `fetchApiCallPreview`); a Playwright scenario for it waits for a running stack (story 6510).

- GIVEN yesterday's bulk change that set Industry to Healthcare on fifty clients
- WHEN the sales manager opens Bulk changes and presses Undo on that row, then Confirm
- THEN the fifty clients show their earlier industries again on the Clients list

#### Scenario: A change older than the window cannot be undone
@e2e exclude covered by BulkJobRowsTest::testNoUndoPastTheWindowButTheDateStaysVisible (phpunit): a job whose reversibleUntil has passed keeps that date and canUndo is false.

- GIVEN a bulk change made ten days ago
- WHEN the user opens Bulk changes
- THEN that row shows the date it stopped being reversible
- AND no Undo action is offered on it
