---
status: done
---

# Contacts Sync Specification

## Purpose

Sync Pipelinq clients and contacts with Nextcloud Contacts via IManager to eliminate duplicate data entry and keep address books current.

Contact **matching and scoring** (deciding whether an incoming vCard already corresponds to an existing Pipelinq client/contact, and how confident that correspondence is) is delegated to OpenRegister's `contacts-actions` integration provider (`ContactMatchingService`), registered through OpenRegister's `pluggable-integration-registry`. Pipelinq MUST NOT carry its own bespoke matching/scoring algorithm; it consumes the provider's output and applies the resulting link. The write-back, import field-mapping, and addressbook-targeting concerns described below remain Pipelinq's responsibility — only the matching/scoring decision is provider-owned.

## Requirements

### Requirement: Contact matching is delegated to the contacts-actions provider [MVP]

Pipelinq MUST resolve whether an inbound Nextcloud contact already corresponds to an existing Pipelinq object by delegating to OpenRegister's `contacts-actions` integration provider (`ContactMatchingService`), obtained from OpenRegister's `pluggable-integration-registry`. Pipelinq MUST NOT implement its own matching heuristics or confidence scoring.

#### Scenario: Sync uses ContactMatchingService for matching

- GIVEN OpenRegister registers `ContactMatchingService` via `pluggable-integration-registry`
- WHEN a Pipelinq sync or import resolves whether a Nextcloud contact is already linked
- THEN the matching decision MUST be delegated to `ContactMatchingService`
- AND the returned match (and its confidence score) MUST drive the `contactsUid` link
- AND no bespoke matching or scoring logic MUST exist in Pipelinq's contact-sync code

#### Scenario: Graceful degradation when the provider is absent

- GIVEN the `contacts-actions` provider is NOT registered (e.g. the OpenRegister version predates `pluggable-integration-registry`, or the provider is disabled)
- WHEN a Pipelinq sync or import runs
- THEN the sync MUST log a warning ("contacts-actions provider unavailable; skipping contact matching") and MUST skip the matching step rather than crash
- AND write-back, field-mapping, and addressbook targeting MUST still complete normally
- AND duplicate detection MAY be degraded (matching is best-effort) until the provider becomes available

### Requirement: Write-Back Sync [MVP]

When a client (person type) or contact is created or updated in Pipelinq, the system MUST sync the data to a Nextcloud addressbook as a vCard.

#### Scenario: Create new contact syncs to Nextcloud
@e2e exclude covered by ContactsSyncWriteBackScenarioTest::testANewClientCreatesAVcardAndStoresItsUid (phpunit): a new person client creates a card without a URI carrying FN, EMAIL and TEL, and the UID the addressbook returns is stored back as contactsUid.
- WHEN a user saves a new client (type: person) or contact in Pipelinq
- THEN the system MUST create a vCard in the user's "Pipelinq CRM" addressbook via IManager
- AND the vCard MUST include: FN (name), EMAIL (email), TEL (phone), ROLE (role for contacts), ORG (client name for contacts)
- AND the Nextcloud contact UID MUST be stored back on the Pipelinq object as `contactsUid`

#### Scenario: Update existing contact syncs changes
@e2e exclude covered by ContactVcardWriterServiceUpdateTest::testEditUpdatesTheExistingCard (phpunit): a linked client's write-back updates its existing card in place (new FN/TEL, still one card).
- WHEN a user updates a client or contact that has a `contactsUid`
- THEN the system MUST update the existing vCard in Nextcloud Contacts
- AND the vCard properties MUST reflect the updated Pipelinq data

#### Scenario: Organization clients sync with ORG property
@e2e exclude covered by ContactVcardPropertyBuilderTest::testBuildPropertiesReturnsFnForClient (phpunit): an organization client's vCard gets FN and ORG both set to the organization name.
- WHEN a client with type "organization" is saved
- THEN the system MUST create/update a vCard with ORG set to the organization name
- AND FN MUST also be set to the organization name (vCard requires FN)

#### Scenario: Sync is graceful when Contacts is disabled
@e2e exclude covered by ContactVcardGoldenTest::testGolden (phpunit): case 'sync, contacts disabled' returns null after only isEnabled() and a debug log, with no read or write.
- WHEN the Nextcloud Contacts app is not installed or IManager is not available
- THEN the system MUST skip the sync silently (log a debug message)
- AND the save operation MUST still succeed normally

### Requirement: Import from Contacts [MVP]

Users MUST be able to search and import contacts from their Nextcloud addressbooks into Pipelinq.

#### Scenario: Search Nextcloud contacts
@e2e exclude covered by ContactSyncServiceCoverageTest::testSearchFormatsResultsAndFlagsLinkedCards (phpunit): search goes through IManager::search and returns name/email/phone/org per card with alreadyLinked set from the linked contactsUids.
- WHEN the user opens the import dialog and types a search query
- THEN the system MUST search across all user addressbooks via IManager
- AND results MUST show: name, email, phone, organization
- AND results that are already linked (matching `contactsUid`) MUST be indicated

#### Scenario: Import selected contact as client
@e2e exclude covered by ContactsSyncScenarioTest::testImportMapsVcardPropertiesBackToPipelinqFields (phpunit): FN/EMAIL/TEL/ORG/URL map to name/email/phone/industry/website, the card UID becomes contactsUid, and type is person, or organization when FN equals ORG.
- WHEN the user selects a Nextcloud contact and clicks import
- THEN a new Pipelinq client MUST be created with mapped fields (FN->name, EMAIL->email, TEL->phone, ORG->industry, URL->website)
- AND the Nextcloud contact UID MUST be stored as `contactsUid`
- AND the client type MUST be "person" (or "organization" if ORG is present but FN matches ORG)

#### Scenario: Import already-linked contact is blocked
@e2e exclude covered by tests/vitest/contactImportDialogFlow.spec.js 'searches 300 ms after typing, encoded, and lists the cards with their meta line' (vitest): of three search results the already linked one reads 'Already linked' and has no import toggle, so only the other two can be selected.
- WHEN the user attempts to import a contact that already has a matching `contactsUid` in Pipelinq
- THEN the system MUST show "Already linked" and prevent duplicate import

### Requirement: Sync Status Indicator [MVP]

Client and contact detail views MUST show whether the entity is linked to a Nextcloud contact.

#### Scenario: Linked entity shows sync badge
@e2e exclude covered by tests/vitest/contactsSyncCard.spec.js "names the address book and today's change when the card exists" (vitest): a record with a contactsUid shows the 'Synced with Contacts' pill and a line naming its address book and last change.
- WHEN viewing a client or contact that has a `contactsUid`
- THEN a "Synced with Contacts" indicator MUST be displayed
- AND the indicator SHOULD show the linked contact name from Nextcloud

#### Scenario: Unlinked entity shows no badge
@e2e exclude covered by tests/vitest/contactsSyncCard.spec.js 'says so when there is no card, without asking the server' (vitest): a record without contactsUid reads 'Not in Contacts' and the card status endpoint is never called.
- WHEN viewing a client or contact without a `contactsUid`
- THEN the "Synced with Contacts" indicator MUST NOT be shown
- AND the card MUST say "Not in Contacts" without asking the server for a card status

### Requirement: Contact sync UI — documented operations

The contact synchronisation screens implemented in this app MUST provide the operations enumerated in this change's tasks.md (for example `loadSettings`, `updateAccounts`, `updateCalendarSync`, `updateSyncEnabled`). Each listed method realises an observable part of contact synchronisation screens and MUST behave as implemented in the current codebase.

**Feature tier**: V1

#### Scenario: Documented operations are available

- GIVEN the frontend component/store is loaded
- WHEN a caller invokes one of the documented operations for contact synchronisation screens
- THEN the operation MUST execute and return a result consistent with the current implementation

---

### Requirement: Contact sync UI — results derived from current CRM state

Operations for contact synchronisation screens MUST read their inputs from the relevant CRM entities/configuration and compute results from that live state (no hard-coded or stubbed responses). Derivations such as formatting, aggregation, filtering and validation MUST reflect the data present at call time.

**Feature tier**: V1

#### Scenario: Results reflect live state
@e2e exclude covered by tests/vitest/contactsSyncCard.spec.js 'follows the record: a cleared contactsUid reads Not in Contacts again' and "names the address book and today's change when the card exists" (vitest): the card reads its status from the record's contactsUid at call time (address book and last change from the server's answer) and turns from Synced with Contacts to Not in Contacts when the record's contactsUid is cleared.

- GIVEN CRM data backing contact synchronisation screens
- WHEN a documented operation runs
- THEN its output MUST be derived from that data
- AND it MUST change when the underlying data changes

---

### Requirement: Contact sync UI — defensive handling of absent or invalid input

Operations for contact synchronisation screens MUST tolerate missing, empty, or malformed input without throwing unhandled errors — returning empty or default results, or surfacing a validation outcome as implemented, rather than crashing the surrounding flow.

**Feature tier**: V1

#### Scenario: Missing input does not crash the flow
@e2e exclude covered by tests/vitest/contactsSyncCard.spec.js 'reads Not in Contacts when the status read fails, without throwing' and 'says so when there is no card, without asking the server' (vitest): a failing status read falls back to Not in Contacts with the update button still there, and a record without contactsUid reads Not in Contacts without a request; without the fallback the read rejects unhandled and the run fails.

- GIVEN an operation for contact synchronisation screens is called with absent or invalid input
- WHEN it executes
- THEN it MUST return a safe default or a validation result
- AND it MUST NOT raise an unhandled exception

### Requirement: vCard Field Mapping Completeness [V1]

The write-back sync MUST map all available Pipelinq fields to their RFC 6350 vCard equivalents so that Nextcloud Contacts shows rich, complete contact cards.

#### Scenario: Client person fields map to vCard properties
@e2e exclude covered by ContactsSyncScenarioTest::testPersonClientFieldsMapToVcardPropertiesAndEmptyOnesAreOmitted (phpunit): a person client yields FN, EMAIL, TEL, URL, ADR and NOTE and no ORG, and empty or null fields are left out.
- GIVEN a Pipelinq client of type "person"
- WHEN the client is synced to Nextcloud Contacts
- THEN the vCard MUST contain the following mapped properties:
  - `name` -> `FN` (formatted name)
  - `email` -> `EMAIL` (typed per entry when the client carries an `emails` list)
  - `phone` -> `TEL` (typed per entry when the client carries a `phones` list)
  - `website` -> `URL`
  - `address` -> `ADR` (structured address per RFC 6350 section 6.3.1)
  - `notes` -> `NOTE`
- AND empty/null Pipelinq fields MUST be omitted from the vCard (not written as blank values)

#### Scenario: Contact person fields map to vCard properties
@e2e exclude covered by ContactsSyncScenarioTest::testContactPersonFieldsMapToVcardProperties (phpunit): a contact person yields FN, EMAIL, TEL, ROLE and ORG, the ORG fetched via ObjectService::find on the client UUID.
- GIVEN a Pipelinq contact person linked to a client organization
- WHEN the contact is synced to Nextcloud Contacts
- THEN the vCard MUST contain:
  - `name` -> `FN`
  - `email` -> `EMAIL`
  - `phone` -> `TEL`
  - `role` -> `ROLE`
  - resolved parent client name -> `ORG`
- AND the ORG property MUST be resolved by fetching the parent client object via ObjectService using the `client` UUID reference

#### Scenario: Import maps vCard properties back to Pipelinq fields
@e2e exclude covered by ContactsSyncScenarioTest::testImportMapsVcardPropertiesBackToPipelinqFields (phpunit): client import maps FN/EMAIL/TEL/ORG/URL to name/email/phone/industry/website; contact import maps FN/EMAIL/TEL and ROLE (TITLE without ROLE) to role.
- GIVEN a Nextcloud contact with FN, EMAIL, TEL, ORG, URL, ROLE, and TITLE properties
- WHEN the contact is imported into Pipelinq as a client
- THEN the mapping MUST be: FN->name, EMAIL->email, TEL->phone, ORG->industry, URL->website
- AND when imported as a contact person, the mapping MUST be: FN->name, EMAIL->email, TEL->phone, ROLE or TITLE->role

### Requirement: Sync Trigger Behavior [V1]

The system MUST define clear trigger points for when sync operations occur, ensuring data stays current without overwhelming the Contacts backend.

#### Scenario: Write-back triggered on explicit save
- GIVEN a user is editing a client or contact in the detail view
- WHEN the user clicks save and the Pipelinq object is persisted
- THEN the frontend MUST POST to `/api/contacts-sync/write-back` with `objectType` and `objectId`
- AND the sync MUST execute synchronously before the save confirmation is shown

#### Scenario: Write-back triggered for contact person save
- GIVEN a user saves a contact person (not just a client)
- WHEN the contact has been modified
- THEN the system MUST also trigger write-back sync for contact persons
- AND the contact detail view MUST call the same `/api/contacts-sync/write-back` endpoint with `objectType=contact`

#### Scenario: No automatic background sync
@e2e exclude covered by ContactsSyncWriteBackScenarioTest::testNoBackgroundJobPullsFromContacts (phpunit): no background job class and no job in info.xml touches Nextcloud Contacts, so only the explicit endpoints reach it.
- GIVEN the current architecture uses on-save sync only
- WHEN a contact is modified directly in Nextcloud Contacts
- THEN Pipelinq MUST NOT automatically detect or pull those changes
- AND the user MUST re-import or manually update the Pipelinq record

### Requirement: Conflict Resolution [V1]

The system MUST handle conflicts between Pipelinq and Nextcloud Contacts data gracefully, using a "last writer wins" strategy.

#### Scenario: Pipelinq overwrites Nextcloud contact on sync
@e2e exclude covered by ContactVcardWriterServiceUpdateTest::testEditUpdatesTheExistingCard (phpunit): write-back calls createOrUpdate on the card holding the existing UID and the Pipelinq values replace the card's old FN/TEL.
- GIVEN a linked contact exists in both Pipelinq and Nextcloud Contacts
- WHEN the user saves the Pipelinq object (triggering write-back)
- THEN the Pipelinq data MUST overwrite the Nextcloud vCard via `createOrUpdate()` with the existing UID
- AND any changes made directly in Nextcloud Contacts since the last sync MUST be replaced

#### Scenario: Import overwrites Pipelinq fields
@e2e exclude covered by ContactSyncControllerTest::testImportOfARichContactCarriesEveryMappedField (phpunit): the real import saves the new object from the card's values with contactsUid set to the card UID.
- GIVEN a user imports a Nextcloud contact that has been updated externally
- WHEN the import creates a new Pipelinq object
- THEN the Nextcloud contact data MUST be used as the authoritative source
- AND the `contactsUid` MUST link the two records for future write-back sync

#### Scenario: UID mismatch is handled gracefully
@test tests/Unit/Service/ContactVcardWriterServiceUpdateTest.php::testMissingCardGetsAFreshUidStoredBack
- GIVEN a Pipelinq object has a `contactsUid` that no longer exists in any Nextcloud addressbook
- WHEN the user triggers a write-back sync
- THEN the system MUST create a new vCard in the addressbook (since `createOrUpdate` with unknown UID creates)
- AND the new UID MUST be stored back on the Pipelinq object, replacing the stale one

### Requirement: Contact Deletion Handling [V1]

The system MUST handle deletion of contacts on either side without causing data loss or orphaned references.

#### Scenario: Deleting a Pipelinq client does not delete the Nextcloud contact
@e2e exclude covered in part by ContactsSyncDeletionScenarioTest::testNoContactsServiceDeletesACard (phpunit): none of the services that reach Nextcloud Contacts calls an addressbook delete, so no client deletion can remove a card; the client delete itself runs in OpenRegister.
- GIVEN a Pipelinq client linked to a Nextcloud contact via `contactsUid`
- WHEN the Pipelinq client is deleted
- THEN the linked Nextcloud contact MUST NOT be deleted
- AND the vCard MUST remain in the user's addressbook

#### Scenario: Externally deleted Nextcloud contact does not break Pipelinq
- GIVEN a Pipelinq client has a `contactsUid` referencing a Nextcloud contact
- WHEN the Nextcloud contact is deleted externally (via Contacts app or CardDAV client)
- THEN the Pipelinq client MUST continue to function normally
- AND the sync status indicator SHOULD show "Contact not found" or degrade gracefully
- AND the next write-back sync MUST create a new vCard and update the `contactsUid`

#### Scenario: Unlink removes the association without deleting either record
- GIVEN a Pipelinq client is linked to a Nextcloud contact
- WHEN the user clicks "Unlink" on the sync status indicator
- THEN the `contactsUid` MUST be cleared from the Pipelinq object
- AND the Nextcloud contact MUST remain untouched
- AND the sync status indicator MUST disappear

### Requirement: Address Book Selection [V1]

The system MUST use a predictable address book for sync operations and support configurable address book targeting.

#### Scenario: Default address book is used for write-back
@e2e exclude covered by ContactVcardWriterServiceCoverageTest::testANewCardGoesIntoTheFirstWritableAddressBook (phpunit): of a read-only book, the system book and two writable books, only the first writable one receives the card.
- GIVEN the user has multiple Nextcloud address books
- WHEN a write-back sync creates a new vCard
- THEN the system MUST use the first addressbook returned by `IContactsManager::getUserAddressBooks()` that the user can write to and that is not the system addressbook
- AND this is typically the user's default "Contacts" addressbook

#### Scenario: Search spans all user address books
@e2e exclude covered by ContactSyncServiceCoverageTest::testSearchFormatsResultsAndFlagsLinkedCards (phpunit): search uses IContactsManager::search (all of the user's books) and each result carries the card's addressBookKey.
- GIVEN the user has multiple address books (e.g., "Contacts", "Work", shared addressbooks)
- WHEN the user searches for contacts to import
- THEN the system MUST search across ALL address books via `IContactsManager::search()`
- AND each result MUST include the `addressBookKey` to identify its source

#### Scenario: No address books available
@e2e exclude covered by ContactVcardWriterServiceCoverageTest::testWriteToAddressBookWithoutAddressBooksReturnsNull (phpunit): with no addressbooks it logs debug 'Pipelinq: No addressbooks available for sync', returns null without throwing and saves nothing.
- GIVEN the user has no addressbooks (e.g., Contacts app recently installed, no default created)
- WHEN a write-back sync is triggered
- THEN the system MUST log a debug message "No addressbooks available for sync"
- AND MUST return null without throwing an exception
- AND the Pipelinq save operation MUST complete successfully

### Requirement: Group and Category Mapping [V1]

The system SHALL support mapping between Pipelinq client types/tags and vCard CATEGORIES to enable filtering in Nextcloud Contacts.

#### Scenario: Client type maps to vCard CATEGORIES
- GIVEN a Pipelinq client with type "organization"
- WHEN synced to Nextcloud Contacts via write-back
- THEN the vCard SHOULD include `CATEGORIES:Pipelinq,Organization`
- AND a person-type client SHOULD include `CATEGORIES:Pipelinq,Person`

#### Scenario: Pipelinq origin is identifiable in Contacts
- GIVEN a vCard was created by Pipelinq sync
- WHEN the user views the contact in Nextcloud Contacts app
- THEN the contact SHOULD be identifiable as originating from Pipelinq (via CATEGORIES or NOTE)
- AND this allows users to filter Pipelinq contacts within the Contacts app

### Requirement: Photo and Avatar Sync [V1]

The system SHALL support syncing profile photos between Pipelinq and Nextcloud Contacts.

#### Scenario: Nextcloud contact photo is available after import
- GIVEN a Nextcloud contact has a PHOTO property in its vCard
- WHEN the contact is imported into Pipelinq
- THEN the system SHOULD store the photo reference or make it available via the Contacts UID
- AND the Pipelinq UI MAY display the Nextcloud contact avatar using the Contacts API avatar endpoint

#### Scenario: Write-back does not overwrite photos
@e2e exclude covered by ContactVcardWriterServiceUpdateTest::testWriteBackKeepsTheCardsPhoto (phpunit): a person client's built properties carry no PHOTO, and the write-back updates FN on the linked card uid-5 while its existing PHOTO stays as it was.
- GIVEN a Nextcloud contact has a PHOTO property set (either uploaded or from an external source)
- WHEN Pipelinq triggers a write-back sync
- THEN the system MUST NOT remove or overwrite the existing PHOTO property
- AND the `createOrUpdate` call MUST omit the PHOTO property if Pipelinq has no photo data

### Requirement: Sync Error Handling [V1]

The system MUST handle sync failures gracefully without interrupting the user's workflow.

#### Scenario: Write-back failure does not block save
@e2e exclude covered by ContactsSyncWriteBackScenarioTest::testAFailingWriteBackIsLoggedAndDoesNotThrow (phpunit): a throwing backend is logged at error level with its message, the sync answers null without throwing and nothing is stored back.
- GIVEN the Nextcloud Contacts backend is temporarily unavailable or throws an exception
- WHEN the user saves a client or contact in Pipelinq
- THEN the Pipelinq object MUST be saved successfully regardless of sync outcome
- AND the sync failure MUST be logged at error level with the exception message
- AND the API response MUST still return success (the write-back is best-effort)

#### Scenario: Import failure returns actionable error
- GIVEN the user attempts to import a Nextcloud contact
- WHEN the contact UID is not found or the Contacts manager is disabled
- THEN the API MUST return HTTP 500 with a clear error message
- AND the frontend MUST display the error to the user

#### Scenario: contactsUid write-back failure is non-fatal
@e2e exclude covered by ContactVcardWriterServiceCoverageTest::testStoreFailureIsLoggedAndUidStillReturned (phpunit): a failing save of contactsUid logs a warning, does not throw, and the created card's UID is still returned.
- GIVEN the write-back sync successfully creates a vCard in Nextcloud
- WHEN storing the returned `contactsUid` back on the Pipelinq object fails
- THEN the system MUST log a warning but MUST NOT throw an exception
- AND the vCard MUST remain in Nextcloud (even though the link is incomplete)
- AND the user can re-sync to establish the link on the next save

### Requirement: Manual Sync Trigger [V1]

Users MUST be able to manually trigger a sync operation for any client or contact, independent of the save flow.

#### Scenario: Re-sync button on linked entity
- GIVEN a client or contact has a `contactsUid` (is linked)
- WHEN the user clicks a "Re-sync" or "Update in Contacts" button
- THEN the system MUST call `/api/contacts-sync/write-back` with the current object data
- AND the Nextcloud contact MUST be updated with the latest Pipelinq data
- AND a success or error notification MUST be shown

#### Scenario: Initial sync button on unlinked entity
- GIVEN a client or contact does NOT have a `contactsUid`
- WHEN the user clicks "Sync to Contacts"
- THEN the system MUST create a new vCard in the user's addressbook
- AND the returned UID MUST be stored as `contactsUid`
- AND the sync status indicator MUST update to show "Synced with Contacts"

### Requirement: Multi-User Sync Isolation [V1]

Each user's sync operations MUST be scoped to their own Nextcloud addressbooks, ensuring data isolation in multi-user environments.

#### Scenario: User A sync does not affect User B addressbooks
- GIVEN User A and User B both use Pipelinq and have separate Nextcloud addressbooks
- WHEN User A triggers a write-back sync for a client
- THEN the vCard MUST be created in User A's addressbook only
- AND User B's addressbooks MUST NOT be modified

#### Scenario: Search results are scoped to the current user
@e2e exclude covered by ContactsSyncWriteBackScenarioTest::testSearchReturnsOnlyWhatTheUsersContactsManagerAnswers (phpunit): the search goes through the contacts manager only, and what it returns for own and shared addressbooks is all that comes back.
- GIVEN User A searches for contacts to import
- WHEN the search query is executed via `IContactsManager::search()`
- THEN results MUST only include contacts from User A's accessible addressbooks
- AND shared addressbooks that User A has access to MUST be included in results

#### Scenario: Shared Pipelinq objects sync per-user
- GIVEN Pipelinq objects are stored in OpenRegister (shared data layer) and visible to multiple users
- WHEN User A syncs a client to Contacts and User B later syncs the same client
- THEN each user MUST get their own vCard in their own addressbook
- AND the `contactsUid` on the Pipelinq object reflects the LAST user who synced (last writer wins)

### Requirement: Performance for Large Address Books [Enterprise]

The system MUST handle large Nextcloud address books efficiently during search and linked-UID detection operations.

#### Scenario: Search is limited to prevent excessive load
@e2e exclude covered by ContactSyncServiceCoverageTest::testSearchFormatsResultsAndFlagsLinkedCards (phpunit): IManager::search is called with ['FN', 'EMAIL', 'TEL', 'ORG'] and ['limit' => 50].
- GIVEN a user has an addressbook with thousands of contacts
- WHEN the user searches via the import dialog
- THEN the search MUST be limited to 50 results via the `limit` option in `IContactsManager::search()`
- AND the search MUST query only FN, EMAIL, TEL, and ORG properties (not all fields)

#### Scenario: Linked UID collection handles large datasets
@e2e exclude covered by ContactsSyncScenarioTest::testLinkedUidCollectionQueries500PerTypeAndMerges (phpunit): findAll is called with limit 500 for the client and for the contact schema and both types' UIDs are merged.
- GIVEN Pipelinq has hundreds of clients and contacts with `contactsUid` values
- WHEN the import dialog checks for already-linked contacts
- THEN the linked UID collection MUST query with a limit of 500 objects per type (client, contact)
- AND results MUST be merged across both types for comprehensive duplicate detection

#### Scenario: Write-back sync is single-object, not batch
@e2e exclude covered by ContactSyncControllerTest::testWriteBackReturnsTheResolvedContactsUid (phpunit): a write-back request syncs exactly one object, once, with the given objectType and objectId.
- GIVEN a user has modified multiple clients in a session
- WHEN each client is saved individually
- THEN each write-back sync MUST operate on a single object at a time
- AND the system MUST NOT attempt to batch-sync all objects (to avoid timeout or lock issues)

#### Scenario: Batch import is sequential
@e2e exclude covered by ContactSyncControllerTest::testEachImportCallHandsExactlyOneContactToTheService (phpunit): two imports are two controller calls, each handing one uid to the service and returning its own object.
- GIVEN a user wants to import multiple Nextcloud contacts
- WHEN the user selects and imports contacts one by one via the import dialog
- THEN each import MUST be a separate API call to `/api/contacts-sync/import`
- AND the UI MUST update the "Already linked" status after each successful import

---

### Requirement: Write-back maps channel arrays to typed vCard properties

When a client or contact carries a non-empty `emails[]` or `phones[]` array, the write-back sync SHALL build the vCard's `EMAIL`/`TEL` properties from that array as multiple typed values (one vCard property per entry, with a `TYPE` parameter derived from the entry's `kind`) rather than from the legacy single `email`/`phone` field. When `socialProfiles[]` is non-empty, the write-back sync SHALL also write an `X-SOCIALPROFILE` property per entry, with `TYPE` set to the entry's `network` and the value set to its `url` (falling back to `handle` when no URL is set). An object whose `emails[]`/`phones[]` array is absent or empty SHALL fall back to the legacy scalar `email`/`phone` field, unchanged from prior behaviour.

#### Scenario: Multiple typed emails write multiple vCard EMAIL properties
@e2e exclude covered by ContactVcardPropertyBuilderTest::testBuildPropertiesUsesTypedEmailsAndPhonesOverLegacyScalar (phpunit): emails[] work/private become two EMAIL entries with type WORK and HOME.

- **GIVEN** a client with `emails: [{kind: "work", value: "a@x.test", primary: true}, {kind: "private", value: "b@x.test", primary: false}]`
- **WHEN** the object is synced to Nextcloud Contacts
- **THEN** the vCard SHALL contain two `EMAIL` properties, `a@x.test` with `TYPE=WORK` and `b@x.test` with `TYPE=HOME`

#### Scenario: Social profiles write X-SOCIALPROFILE properties
@e2e exclude covered by ContactVcardPropertyBuilderTest::testBuildPropertiesIncludesSocialProfiles (phpunit): a linkedin profile becomes an X-SOCIALPROFILE entry with its url as value and type linkedin.

- **GIVEN** a contact with `socialProfiles: [{network: "linkedin", url: "https://linkedin.com/in/jane", handle: "jane"}]`
- **WHEN** the object is synced to Nextcloud Contacts
- **THEN** the vCard SHALL contain an `X-SOCIALPROFILE` property with value `https://linkedin.com/in/jane` and `TYPE=linkedin`

#### Scenario: Empty channel arrays fall back to the legacy scalar field

- **GIVEN** a client with `emails: []` and a non-empty legacy `email` field
- **WHEN** the object is synced to Nextcloud Contacts
- **THEN** the vCard's `EMAIL` property SHALL be built from the legacy `email` field, matching pre-existing behaviour

@e2e exclude vCard property construction is a PHP service method with no direct UI surface — the resulting vCard is written to Nextcloud Contacts via IManager, not rendered in Pipelinq; covered by PHPUnit (ContactVcardPropertyBuilderTest)

### Requirement: Import maps typed vCard properties to channel arrays

When a Nextcloud contact's `EMAIL`/`TEL` properties carry `TYPE` information (the IManager search `types` option), importing that contact into a Pipelinq client or contact SHALL build `emails[]`/`phones[]` with one entry per vCard property, `kind` derived from the vCard `TYPE` (falling back to `other` when no mapping applies), and the first entry marked `primary`. The legacy scalar `email`/`phone` field SHALL be set from the primary entry's value, matching the array. An `X-SOCIALPROFILE` property SHALL be imported into `socialProfiles[]`, with `network` matched case-insensitively against the network enum (falling back to `other`) and the value stored as `url` when it looks like a URL, else as `handle`.

#### Scenario: Multiple typed EMAIL/TEL import as typed arrays
@e2e exclude covered by ContactDataBuilderTest::testBuildClientImportDataTypedEmailsAndPhones (phpunit): WORK/HOME EMAIL import as emails[] work/private with the first primary and verified false, and email equals the first value.

- **GIVEN** a Nextcloud contact with `EMAIL: [{type: "WORK", value: "a@x.test"}, {type: "HOME", value: "b@x.test"}]`
- **WHEN** the contact is imported into Pipelinq
- **THEN** the created object's `emails[]` SHALL be `[{kind: "work", value: "a@x.test", primary: true, verified: false}, {kind: "private", value: "b@x.test", primary: false, verified: false}]`
- **AND** the legacy `email` field SHALL be `"a@x.test"`

#### Scenario: An untyped or unmapped TYPE imports as kind "other"

- **GIVEN** a Nextcloud contact with a `TEL` property carrying no `TYPE` parameter
- **WHEN** the contact is imported into Pipelinq
- **THEN** the imported `phones[]` entry's `kind` SHALL be `"other"`

@e2e exclude vCard property parsing is a PHP service method (ContactDataBuilder) consumed by the import API, not directly rendered; covered by PHPUnit

### Requirement: Existing records backfill channel arrays on upgrade

On upgrade, every existing `client` and `contact` object whose `emails[]`/`phones[]` array is missing or empty SHALL have that array seeded from its legacy scalar `email`/`phone` field, as a single entry with `kind: "work"`, `primary: true` and `verified: false`. A record whose array is already non-empty SHALL NOT be modified. The backfill SHALL be idempotent: running it again SHALL make no further change.

#### Scenario: A legacy record gets its arrays seeded
@e2e exclude repair step / migration: runs on install or upgrade, not from a page; no browser surface

- **GIVEN** a client with `email: "info@acme.example"` and no `emails` property
- **WHEN** the backfill repair step runs
- **THEN** the client's `emails[]` SHALL become `[{kind: "work", value: "info@acme.example", primary: true, verified: false}]`

#### Scenario: A record with existing arrays is left untouched

- **GIVEN** a client whose `emails[]` already has one or more entries
- **WHEN** the backfill repair step runs
- **THEN** the client's `emails[]` SHALL remain exactly as it was, and no save SHALL occur for that field

@e2e exclude an upgrade repair step (IRepairStep) runs during app install/update, outside any user-driven flow a browser session can trigger; covered by PHPUnit (BackfillContactChannelArraysTest)

### Requirement: Write-back updates the existing card

The write-back of a client or contact that is linked to a Nextcloud contact
MUST update that contact's existing card, in the addressbook that holds it,
and MUST NOT create a second card with the same UID. Only when no addressbook
of the user holds the linked UID MAY a new card be created under that UID, in
a writable addressbook that is not the system addressbook.

#### Scenario: Editing the phone of a client whose contact exists
@e2e exclude covered by ContactVcardWriterServiceUpdateTest::testEditUpdatesTheExistingCard (phpunit): the write-back returns the UID, the card's TEL becomes 010-2222222 and the book still holds one card.

- GIVEN a client linked to a Nextcloud contact whose card has phone 010-1111111
- WHEN the user changes the client's phone to 010-2222222 and saves
- THEN the write-back answers success
- AND the contact's card has phone 010-2222222
- AND the addressbook still holds one card with that UID

#### Scenario: The card lives in another addressbook
@e2e exclude covered by ContactVcardWriterServiceUpdateTest::testEditFindsTheCardInASecondAddressBook (phpunit): the card in the second addressbook is updated and the first addressbook stays empty.

- GIVEN the linked card is in the user's second addressbook
- WHEN the write-back runs
- THEN that card is updated
- AND no card is created in the first addressbook

#### Scenario: The card was deleted
@e2e exclude covered by ContactVcardWriterServiceUpdateTest::testMissingCardIsRecreatedInAWritableAddressBook (phpunit): with no book holding the UID, a card with that UID is created in the writable book and not in the system book.

- GIVEN no addressbook holds the linked UID
- WHEN the write-back runs
- THEN a card with that UID is created in a writable addressbook that is not the system addressbook

### Requirement: A failed write-back is shown to the user

When the write-back to Nextcloud Contacts fails, the user MUST be told that the
change is saved in Pipelinq but not in Nextcloud Contacts. The saved client
MUST stay saved.

#### Scenario: The server refuses the write-back

@e2e exclude covered by tests/vitest/contactWriteBackFailure.spec.js 'tells the user when the server refuses the write-back' and 'carries the Dutch failure text in the frontend catalogue' (vitest): a failed POST /api/contacts-sync/write-back shows exactly the English text, and l10n/nl.js carries the Dutch one
- GIVEN the user saved a change to a client's name, email or phone
- WHEN `POST /api/contacts-sync/write-back` fails
- THEN an error toast reads "Your changes are saved here, but not in Nextcloud Contacts. The contact there still has the old details."
- AND in Dutch "Uw wijzigingen zijn hier opgeslagen, maar niet in Nextcloud Contactpersonen. Het contact daar heeft nog de oude gegevens."

### Requirement: A user controls and sees their contacts sync

The user settings dialog MUST show a Contacts section with:

- the number of linked clients and contact persons;
- the addressbook new cards go to;
- a write-back switch, on by default;
- the last full run, with the records whose card could not be written.

With the switch off, a save MUST NOT write the linked card. A full run MUST write every linked record back, and MUST require the same CRM capability as a single write-back.

#### Scenario: write-back off
@e2e exclude covered by ContactSyncControllerTest::testWriteBackIsSkippedForAUserWhoTurnedItOff (phpunit): with write-back off the endpoint never calls syncToContacts and answers 200 {success: true, skipped: true}.

- GIVEN Pieter turned write-back off
- WHEN he saves Sanne de Vries's phone number
- THEN her Nextcloud contact keeps the old number
- AND no error is shown

#### Scenario: a full run with a failure

- WHEN Pieter clicks "Nu synchroniseren"
- THEN every linked record is written back
- AND the section names the record whose card could not be written

## Implementation Notes

### Current Implementation Status

**Fully implemented.** All MVP requirements (write-back sync, import from contacts, sync status indicator) are implemented.

Implemented:
- **Write-back sync**: `lib/Service/ContactSyncService.php` -- `syncToContacts()` delegates to `ContactVcardService`. Called automatically from `src/views/clients/ClientDetail.vue` on save (`syncToContacts()` method POSTs to `/api/contacts-sync/write-back`).
- **vCard creation/update**: `lib/Service/ContactVcardService.php`, `ContactVcardWriterService.php`, `ContactVcardPropertyBuilder.php` -- creates/updates vCards in a "Pipelinq CRM" addressbook via `IContactsManager`. Maps Pipelinq fields to vCard properties (FN, EMAIL, TEL, ORG, ROLE, URL, ADR, NOTE).
- **Import from contacts**: `lib/Service/ContactSyncService.php` -- `searchContacts()` searches Nextcloud addressbooks via `IContactsManager::search()` across FN, EMAIL, TEL, ORG fields. `importContact()` creates a Pipelinq client or contact from a Nextcloud contact. `ContactImportService.php` handles the field mapping (FN->name, EMAIL->email, TEL->phone, ORG->industry/org).
- **Already-linked / matching detection**: matching and scoring is delegated to OpenRegister's `contacts-actions` provider (`ContactMatchingService`) per the "Contact matching is delegated to the contacts-actions provider" requirement. `searchContacts()` marks results with `alreadyLinked: true` based on the provider's match decision. When the provider is absent, matching is skipped (best-effort) and only the inexpensive `contactsUid`-equality check remains as a fallback indicator.
- **API routes**: `GET /api/contacts-sync/search` (search Nextcloud contacts), `POST /api/contacts-sync/import` (import contact), `POST /api/contacts-sync/write-back` (sync to Nextcloud).
- **Controller**: `lib/Controller/ContactSyncController.php` -- handles all three endpoints with input validation and error handling.
- **Import dialog**: `src/components/ContactImportDialog.vue` -- UI for searching and importing Nextcloud contacts.
- **Sync status indicator**: `src/views/clients/ClientDetail.vue` shows a "Synced with Contacts" badge when `clientData.contactsUid` is set.
- **Graceful degradation**: `ContactVcardService::syncToContacts()` returns null when contacts manager is disabled. `ContactSyncService::searchContacts()` returns empty array. `ContactSyncService::importContact()` throws `RuntimeException` when not available.
- **Error handling**: `ContactVcardWriterService` logs errors and returns null on failure. `storeContactsUidOnObject()` catches exceptions and logs warnings without re-throwing.
- **Data model**: Both `client` and `contact` schemas include a `contactsUid` property (type: string, visible: false).
- **`ContactDataBuilder.php`** -- builds Pipelinq object data from Nextcloud contact properties for import, including client type detection (person vs organization based on FN/ORG match).

NOT implemented (ADDED requirement gaps):
- Contact detail view does not trigger write-back sync on save (only client detail does).
- Contact detail view does not show "Synced with Contacts" badge (only client detail does).
- No CATEGORIES property mapping for client type tagging in vCards.
- No photo/avatar sync support.
- No "Unlink" action on the sync status indicator.
- No dedicated "Re-sync" button (sync only happens during save flow).
- Multi-user sync isolation has a known limitation: `contactsUid` on shared Pipelinq objects reflects the last user who synced, not per-user linking.
- No batch import UI (users must import one at a time, which is intentional for V1).

### See Also
- `openspec/specs/openregister-integration/spec.md` — CURRENT exemplar for OpenRegister/`createObjectStore` consumption; the `contacts-actions` provider is registered through the same OpenRegister integration surface.
- OpenRegister `pluggable-integration-registry` / `contacts-actions` provider (`ContactMatchingService`) — owns the matching/scoring algorithm this spec delegates to.

### Standards & References
- vCard RFC 6350 -- field conventions for FN, EMAIL, TEL, ORG, ROLE, ADR, URL, NOTE, CATEGORIES, PHOTO
- Nextcloud Contacts IManager API (`OCP\Contacts\IManager`) -- used for search and CRUD
- CardDAV (RFC 6352) -- underlying protocol for Nextcloud Contacts storage
- Nextcloud IAddressBook interface -- `createOrUpdate()` for vCard write operations

### Specificity Assessment
- The spec is specific and well-aligned with the implementation. All scenarios are testable.
- **Fully implementable as-is** -- MVP requirements are largely already implemented.
- **Minor gap**: The spec says write-back sync covers both clients and contacts, but contact person saves do not currently trigger sync.
- **Minor gap**: The spec does not specify what happens if the Nextcloud contact is deleted externally -- ADDED requirement "Contact Deletion Handling" covers this.
- **ADDED requirements** cover 12 additional concerns: vCard field mapping completeness, sync triggers, conflict resolution, deletion handling, address book selection, group/category mapping, photo sync, error handling, manual sync trigger, multi-user isolation, and performance for large address books.
