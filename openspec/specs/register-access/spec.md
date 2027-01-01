# register-access Specification

## Purpose
Pipelinq's registers are readable only by staff: the CRM group works them, an optional read group reads clients, contacts and tickets without writing, and an account in neither group sees nothing. From change close-pipelinq-register-to-staff.

## Requirements

### Requirement: Pipelinq's registers are closed to everybody outside the staff

The `pipelinq`, `pipelinq-portal` and `sla` registers SHALL grant read, create, update, delete and export only to the staff group `sales` and the system account `user:pipelinq-system` (administrators bypass OpenRegister's checks). No schema rule SHALL name `authenticated`, except the read and export of the shared vocabularies partyKind, partyFieldSet, partyIndicator, product and productCategory, and rules that admit a user to an object only through a `match` on that user (a booking's handler, below). The service-account grants (`pipelinq-messaging-service`, `pipelinq-portal-service`) and the `public` create on `lead` SHALL be kept.

#### Scenario: A signed-in account outside the staff reads no tickets or clients
@e2e exclude covered by RegisterAccessDeclaredTest::testEveryRegisterIsClosedToEverybodyButTheStaff and ::testNoSchemaGrantsEverySignedInAccount (phpunit): every verb of the pipelinq, pipelinq-portal and sla registers is granted only to the staff and the system account, and no ticket or client rule names `authenticated`; that OpenRegister then returns no objects is its own authorization check
- **GIVEN** a Nextcloud account in no group, or only in the resident group
- **WHEN** it lists `/apps/openregister/api/objects/pipelinq/ticket` or `client`
- **THEN** OpenRegister returns no objects

#### Scenario: The website form and the service accounts keep working
@e2e exclude covered by RegisterAccessDeclaredTest::testServiceAccountsAndTheWebFormKeepTheirGrants (phpunit): the messaging service account keeps create and update on ticket and the channel schemas, the portal service account keeps its portal schemas, and the public lead create stays for the website form.
- **GIVEN** the closed registers
- **WHEN** an anonymous visitor submits the website form, a provider webhook writes as the messaging account, or the portal writes as the portal account
- **THEN** their grants are unchanged, and the web form intake, which writes as `pipelinq-system`, is granted through `user:pipelinq-system`

#### Scenario: The shared vocabularies stay readable
@e2e exclude covered by StaleAuthenticatedGrantsTest::testTheSharedVocabulariesAreReadableButNotWritableByEveryAccount (phpunit): in the merged register partyKind, product, productCategory, partyFieldSet and partyIndicator grant every signed-in account (authenticated) read, and none of them grants it create, update or delete
- **GIVEN** a signed-in account in another app (a dossiq handler, a shillinq user)
- **WHEN** that app reads party kinds or products as the account
- **THEN** it gets them, and it cannot write them

### Requirement: The configured CRM group is granted wherever the staff group is

When the app config `crm_group` names a group, pipelinq SHALL grant it on every register and schema verb that grants `sales`, after every import and when the setting is saved; a group that is replaced SHALL be taken out. A setting naming `authenticated`, `public`, `admin` or nothing SHALL grant nothing.

#### Scenario: The KCC group reads the tickets
@e2e exclude covered by RegisterAccessSyncTest::testTheSyncWritesTheRegistersAndTheirSchemas (phpunit): with crm_group zuiddrecht-kcc every staff verb written for the registers and the client, contact and ticket schemas carries zuiddrecht-kcc beside sales, and the portal schemas are not written.
- **GIVEN** `crm_group` = `zuiddrecht-kcc`
- **WHEN** the register is imported
- **THEN** every verb that grants `sales` also grants `zuiddrecht-kcc`, and the portal schemas, which grant no staff, are untouched

#### Scenario: Changing the group moves the grant
@e2e exclude covered by RegisterAccessSyncTest::testAChangedSettingReplacesThePreviousGroup (phpunit): with the previous group kcc-oud and the new group kcc-nieuw, every verb loses kcc-oud and gains kcc-nieuw beside sales; the hook that runs the sync when the setting is saved is not exercised here
- **GIVEN** `crm_group` changes from `kcc-oud` to `kcc-nieuw`
- **WHEN** the setting is saved
- **THEN** `kcc-oud` is taken out and `kcc-nieuw` granted

### Requirement: A configured read group reads the parties and contact moments and writes nothing

When the app config `crm_read_group` names a group, pipelinq SHALL grant it `read` and `export`, and never create, update or delete, on exactly the schemas other apps read as the signed-in user for the party panel and the contact moments: client, contact, ticket and partyIndicatorValue. A group the setting no longer names SHALL be taken out, however the setting changed (the settings screen, an example set, `occ config:app:set`). A setting naming `authenticated`, `public`, `admin`, `sales` or nothing SHALL grant nothing. The Zuiddrecht example set SHALL set it to `dossiq-medewerkers`. The kvk example set SHALL set it to the cast's staff group (`{{cast:medewerkers.gid}}`).

#### Scenario: A case handler reads a party and cannot change it
@e2e exclude covered by RegisterAccessSyncTest::testAReadGroupMemberReadsAClientAndCannotUpdateIt (phpunit): after the sync with crm_read_group dossiq-medewerkers, the handler's read of a client is permitted and create, update and delete are refused.
- **GIVEN** `crm_read_group` = `dossiq-medewerkers` and a handler in that group only
- **WHEN** the registers are synced and the handler reads a client, then tries to update it
- **THEN** OpenRegister's permission check grants the read and refuses the update, create and delete

#### Scenario: The read group reaches only the party and contact-moment schemas
@e2e exclude covered by RegisterAccessSyncTest::testTheReadGroupReachesOnlyThePartyAndContactMomentSchemas (phpunit): after a sync the read group is on read and export of client, ticket and contact and on no write verb, and the three registers, the lead, segment and portal-account schemas do not name it; adding lead to READ_SCHEMAS fails it. partyIndicatorValue is asserted by name in READ_SCHEMAS only, the test's shipped set has no such schema.
- **GIVEN** the same setting
- **WHEN** the registers are synced
- **THEN** client, contact, ticket and partyIndicatorValue grant the group read and export, and no register and no other schema names it

#### Scenario: Changing the setting removes the old group
@e2e exclude covered by RegisterAccessSyncTest::testAChangedReadGroupIsTakenOutWhicheverWayItChanged and ::testNothingChangedReadsNothing (phpunit): a crm_read_group changed straight in app config from dossiq-medewerkers to zaakbehandelaars is swapped on the next sync, and a sync with nothing changed reads nothing.
- **GIVEN** `dossiq-medewerkers` was applied
- **WHEN** the setting changes to `zaakbehandelaars`, written straight to app config as an example set does
- **THEN** the next sync (the background job, the settings save or the next import) takes `dossiq-medewerkers` out and grants `zaakbehandelaars`; while nothing changed, the job reads nothing

#### Scenario: Every KvK colleague reads the parties of the kvk set
- **GIVEN** the kvk example set is installed
- **WHEN** its appConfig is applied
- **THEN** `crm_group` is the cast's KCC group and `crm_read_group` is the cast's staff group, so a registration employee reads a client and its contact moments and changes neither
- @e2e exclude PHPUnit `KvkExampleSetTest::testTheStaffReadTheCrmAndTheKccWorksIt`; the kvk-demo smoke test checks the instance

### Requirement: The handler of a booking reads and updates it

An appointment booking SHALL be readable and updatable by the Nextcloud user named in its `assignee`, also when that
user is in none of the staff groups. Create, delete and export SHALL stay with the staff (the `sales` group, the
configured CRM group and the system account). The rule SHALL follow the field: a booking whose `assignee` names
another user SHALL NOT be readable through this rule.

#### Scenario: a case handler outside the CRM group counts their own appointment
@e2e exclude covered by BookingHandlerAccessTest::testReadAndUpdateAdmitTheHandler and ::testOpenRegisterAdmitsOnlyTheHandler (phpunit): the booking's read admits the staff plus a match on `assignee` = the signed-in user, and OpenRegister's ConditionMatcher admits a booking assigned to sanne for sanne (the second test needs an OpenRegister checkout and skips without one); the count itself is OpenRegister's
- **GIVEN** a booking today with `assignee` `sanne`, and `sanne` in no staff group
- **WHEN** `sanne` counts bookings with `assignee = @me` starting today
- **THEN** the count is 1

#### Scenario: another employee's booking stays closed
@e2e exclude covered by BookingHandlerAccessTest::testOpenRegisterAdmitsOnlyTheHandler (phpunit): OpenRegister's ConditionMatcher refuses a booking assigned to yusuf, one without an assignee and one without the field, for sanne (needs an OpenRegister checkout, skips without one)
- **GIVEN** a booking with `assignee` `yusuf`
- **WHEN** `sanne`, in no staff group, lists bookings
- **THEN** that booking is not in the list

#### Scenario: the staff keep their rights
@e2e exclude covered by BookingHandlerAccessTest::testOtherVerbsStayWithTheStaff (phpunit): in the merged register the appointmentBooking create, delete and export lists equal the pipelinq register's staff block, with the same verbs
- **WHEN** the register configuration is imported
- **THEN** the booking's create, delete and export lists equal the `pipelinq` register's staff block
