# data-portability Specification

## Purpose
Everything a customer keeps in pipelinq can leave the product in open formats, in one action, when they decide to leave. Covers row take-your-data. Board PqBiExport.

## Requirements

### Requirement: Every schema can leave in an open format (REQ-DPE-001)

The system SHALL be able to export the objects of every schema in the pipelinq register in at least one open, documented format (CSV, JSON Lines or Parquet), with all their properties, including relations as object identifiers. No schema SHALL be excluded from export.

#### Scenario: An export job over a schema

@e2e exclude covered by tests/Unit/Service/Export/ExportOwnerSessionTest.php::testARunReadsEachSchemaAsTheJobsOwner (the run reads each schema while the job's owner is the active user and the previous user comes back) and tests/Unit/Service/Export/ExportOwnerSessionTest.php::testARunWhoseOwnerIsGoneReadsNothingAndFails (a run without its owner reads nothing and is recorded as failed); the owner's read rights themselves are OpenRegister's (phpunit)

- GIVEN an export job for schema `lead` with format JSON Lines
- WHEN the job runs
- THEN every lead the job's owner may read is written as one JSON object per line with all its properties

#### Scenario: A schema added later
@e2e exclude covered by FullExportServiceTest::testEveryDeclaredSchemaIsExportable (phpunit): the exportable schema list is read from pipelinq_register.json and every register.d fragment, so a schema a release adds is listed without a code change; the test compares the list with the schemas the files declare
- GIVEN a new schema added to the pipelinq register in a release
- WHEN an administrator lists the schemas an export can include
- THEN the new schema is in the list

### Requirement: An administrator can download all data in one archive (REQ-DPE-002)

An administrator SHALL be able to start "Export all data" from the BI export page. The system SHALL build, in a background job, one ZIP archive containing for every schema of the pipelinq register a JSON Lines file and a CSV file of all its objects, the schema definitions as JSON Schema, the files attached to objects under their object identifier, and a `manifest.json` listing each schema with its object count and the export time. When the archive is ready the administrator SHALL get a Nextcloud notification with a download link, and the archive SHALL be stored in the administrator's Nextcloud Files. Only administrators SHALL be able to start the export, and the archive SHALL hold all objects regardless of per-user read rules.

#### Scenario: A customer leaves
@e2e exclude covered by FullExportControllerTest::testAnAdministratorQueuesTheExport and testQueueingRecordsTheState (phpunit), tests/vitest/fullExportSection.spec.js 'starts an export and shows it queued, with the button off' (vitest), FullExportJobTest::testAReadyArchiveIsAnnounced and NotifierExportSubjectTest::testAReadyArchiveLinksToTheFile (phpunit), and FullExportServiceTest::testTheArchiveIsStoredInTheAdministratorsFiles (phpunit): the click queues a background job and the page says it is queued; the job announces the ready archive with a notification that links to the file, stored as pipelinq-export-<date>.zip in the administrator's Files
- GIVEN an administrator on the BI export page
- WHEN they click Export all data
- THEN a background job starts and the page says the archive is being prepared
- AND when it is done the administrator gets a notification and finds `pipelinq-export-<date>.zip` in their Files

#### Scenario: The archive is complete
@e2e exclude covered by FullExportServiceTest::testTheArchiveHoldsEverySchemaInBothFormatsWithAManifest and FullExportAttachedFilesTest::testAttachedFilesArePresentUnderTheirObjectIdentifier (phpunit): the archive holds a JSON Lines and a CSV file per schema, the schema definitions and a manifest.json with each schema's object count, and attached files sit under their object identifier; the counts are smaller than the scenario's, the rule is the same
- GIVEN a register with 1,200 clients, 340 leads and 90 attached files
- WHEN the archive is opened
- THEN `manifest.json` lists client 1,200 and lead 340, and the 90 files are present under their object identifiers

#### Scenario: A user who is not an administrator
@e2e exclude covered by FullExportControllerTest::testANonAdministratorIsRefused (phpunit) and tests/vitest/fullExportSection.spec.js 'stays hidden for anyone the server refuses' (vitest): a non-administrator starting the full export gets 403 with nothing queued, and the section with Export all data is not rendered once the server refuses the state read; forcing the section visible or answering 200 fails them.
- GIVEN a user without administrator rights
- WHEN they open the BI export page
- THEN there is no Export all data action, and the API refuses the request with 403
