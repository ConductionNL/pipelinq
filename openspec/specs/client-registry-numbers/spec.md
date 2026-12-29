# client-registry-numbers Specification

## Purpose

A company's official numbers live on its client record, each with a check
status, and empty company details can be filled from the KvK register for many
clients at once. From pipelinq matrix rows `clients-identifiers` and
`clients-bulk-enrichment`.

## Requirements

### Requirement: An organisation client holds its official numbers (REQ-CRN-001)

An organisation client SHALL hold a list of identifiers, each with a scheme
(KvK, RSIN, VAT, DUNS or OIN) and a value. The system SHALL refuse a value that
does not match its scheme's format, including the eleven test for RSIN.

#### Scenario: An account manager adds a KvK number
@e2e exclude covered in part by ClientIdentifierServiceTest (phpunit, the test at line 436 saves a KvK number 12345678 and an NL VAT number and reads both back with checkStatus unchecked, and ::testValidNumbersPassPerScheme accepts the number): the saved identifier carries status unchecked. That the Identifiers section on ClientDetail lists it is not asserted by a test yet

- GIVEN an account manager on ClientDetail of the organisation Bakkerij de Korenschoof
- WHEN they add identifier KvK 12345678 and save
- THEN the Identifiers section lists KvK 12345678 with status unchecked

#### Scenario: A malformed RSIN is refused
@e2e exclude covered by ClientIdentifierFormatGuardTest::testAMalformedIdentifierOnAnUpdateIsRefused (phpunit): the save of RSIN 123456789 is stopped before it is stored, with the message that the RSIN fails the eleven test; ClientIdentifierServiceTest::testInvalidNumbersAreRefusedPerScheme asserts that message.

- GIVEN an account manager adding identifier RSIN 123456789 that fails the eleven test
- WHEN they save
- THEN the form shows that the RSIN is not valid
- AND the client keeps its earlier identifiers

### Requirement: A number can be checked against its register (REQ-CRN-002)

The Identifiers section SHALL offer Check on a KvK and a VAT number. A KvK check
SHALL use OpenRegister's KvK leaf. A VAT check SHALL use shillinq's VIES
service when shillinq is installed. The system SHALL record the status, the
time and the source of the check on the identifier.

#### Scenario: A KvK number is found in the register
@e2e exclude covered by ClientIdentifierServiceTest::testAKvkNumberTheRegisterKnowsIsValid (phpunit): a KvK number the register returns checks as status valid, with the check date and source KvK; testACheckStoresItsOutcomeOnTheIdentifier asserts the outcome is saved on that identifier row.

- GIVEN a client with KvK 12345678 that the KvK register knows
- WHEN the account manager presses Check on it
- THEN the row shows status valid, today's date and source KvK

#### Scenario: VAT cannot be checked without shillinq
@e2e exclude covered by ClientIdentifierServiceTest::testWithoutShillinqAVatNumberStaysUnchecked (phpunit): without shillinq, VAT DE123456789 stays status unchecked with source 'shillinq not installed'.

- GIVEN an instance without shillinq and a client with VAT DE123456789
- WHEN the account manager presses Check on the VAT number
- THEN the row shows status unchecked with the reason that shillinq is not installed

### Requirement: Empty company details can be filled from KvK in bulk (REQ-CRN-003)

The Clients list SHALL offer Fill in from KvK on selected organisations. It
SHALL run as an OpenRegister bulk job that is previewed before it writes, SHALL
fill only empty fields, SHALL skip a client without a KvK number and say why,
and SHALL be undoable from the Bulk changes page.

#### Scenario: Twenty clients get their missing addresses
@e2e exclude covered by FillFromKvkActionTest::testTwentyClientsEightWithoutAnAddressGetTheirAddress (phpunit, the action the Bulk changes dialog runs): of twenty organisations with KvK numbers, the eight without an address are applied and written with the KvK place and the twelve that already hold the values are skipped as "already has these values", so the preview's eight to change and twelve unchanged follow; writing a filled client too fails it. The dialog's own counts and the client page after Confirm are drawn by OpenRegister's Bulk changes page and stay a browser concern.

- GIVEN twenty selected organisations with KvK numbers, eight of them without an address
- WHEN a user chooses Fill in from KvK and presses Preview
- THEN the dialog says 8 records will change and 12 already have these values
- AND after Confirm the eight clients show the KvK address on ClientDetail

#### Scenario: A client without a KvK number is skipped

- GIVEN a selected organisation with no KvK identifier
- WHEN the fill runs
- THEN that client is listed as skipped with the reason no KvK number
- AND its fields are unchanged
@e2e exclude covered by FillFromKvkActionTest::testAClientWithoutAKvkNumberIsSkipped (phpunit): the reason is 'no KvK number', nothing is looked up and no patch is made

### Requirement: Empty person details can be filled from a public source in bulk (REQ-CRN-004)

**Status**: not built. The change `clients-registry-numbers-and-enrichment` (archived 2026-11-21) built the company fill only: person data from the BRP may be read for a stated purpose and one person at a time, so its proposal left a bulk fill of person records out.

The contacts list SHALL offer a bulk fill of empty person fields from a configured public source, shown as a preview before it writes, and SHALL fill only fields that are empty.

#### Scenario: Four contacts get a job title
@e2e exclude covered in part by tests/vitest/bulkFillFromKvkModal.spec.js ("previews a fill-from-kvk job on the selection and shows its counts" and "commits the previewed job, refreshes the list and closes", vitest): Preview starts the `pipelinq:fill-from-kvk` job on the selected ids and the dialog says how many records will change and how many are skipped, and Confirm commits that same job. That only the four contacts without a job title gain values is the job's own behaviour on the server and is not asserted by a test here

- GIVEN ten selected contacts, four of them without a job title
- WHEN a user chooses Fill in from public data and presses Preview
- THEN the preview says four records will change
- AND after Confirm only those four contacts gain the values found
