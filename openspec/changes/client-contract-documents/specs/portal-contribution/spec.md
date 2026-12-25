## ADDED Requirements

### Requirement: A client opens the papers of its contract on the portal

The `clientContracts` collection SHALL declare a `documents` provider `contractDocuments` that lists only the files on the opened contract that were released (shared) in OpenRegister, oldest first, each as `{id, title, kind, group, date, file, mimeType, size}`. `group` SHALL be the folder the paper belongs in by the words of its file name: `SLA`, `Privacy`, `Rapportages`, otherwise `Contracten`. A failed read SHALL list nothing. The organisation's `contracts` page SHALL end with a documents block over `clientContracts` with `eachRecord`, `together` and `groupBy: group`.

#### Scenario: The released papers of a contract are listed by folder
@e2e exclude covered by ContractDocumentsTest::testTheReleasedFilesReadAsEntriesOldestFirst (phpunit): only shared files of con-1 are asked; the signed contract, the SLA and the processing agreement read oldest first under Contracten, SLA and Privacy.

- **GIVEN** a contract of organisation `org-1` with a released signed contract, SLA and processing agreement
- **WHEN** a contact of `org-1` opens the Contracten page
- **THEN** the three papers are listed oldest first under Contracten, SLA and Privacy

#### Scenario: A paper's folder follows its name
@e2e exclude covered by ContractDocumentsTest::testAPapersFolderFollowsItsTitle (phpunit): service-level-agreement reads SLA, DPA_signed Privacy, Maandrapportage Rapportages, Islands offerte Contracten.

- **GIVEN** a released paper named "DPA_signed.pdf"
- **WHEN** the contract's papers are listed
- **THEN** the paper is in the Privacy folder

#### Scenario: A failed read lists nothing
@e2e exclude covered by ContractDocumentsTest::testAFailureAnswersNothing (phpunit): a throwing file service, a non-file node, no OpenRegister and an empty id all answer an empty list.

- **GIVEN** OpenRegister cannot read the contract's folder
- **WHEN** the contract's papers are listed
- **THEN** no paper is listed

#### Scenario: The contracts page lists every contract's papers
@e2e exclude covered by ContractDocumentsTest::testTheContractsPageListsThePapersOfEveryContract (phpunit): clientContracts declares the contractDocuments provider and the contracts page ends with the documents block (eachRecord, together, groupBy group).

- **GIVEN** the client audience's contribution
- **WHEN** portaliq reads its collections and pages
- **THEN** `clientContracts` declares the `contractDocuments` provider
- **AND** the `contracts` page lists the papers of every contract in one card, headed by folder
