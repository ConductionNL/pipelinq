# client-insight Specification

## Purpose
An account manager sees a written summary of a client's recent history and a
risk level with its reasons. From pipelinq matrix rows `clients-ai-summary` and
`clients-churn-risk`.

## Requirements

### Requirement: Every client carries a risk level with its reasons (REQ-CIN-001)

The system SHALL give every client a risk level of low, medium or high, computed
from named signals: expiring or churned contracts, detractor survey answers,
open complaints, breached SLAs and time since the last contact. Each level SHALL
come with the reasons that produced it. The system SHALL recompute it daily and
when a contract status or a survey classification changes.

#### Scenario: A churned contract puts a client at risk
@e2e exclude not covered: ClientRiskServiceTest::testContractSignals (phpunit) proves a churned contract adds 40 points and is named with its record, but 40 points is level medium (high starts at 60, testLevelBoundaries), so a client whose only signal is one churned contract is not at risk high as this Then says; the At risk filter and the link on ClientDetail are not asserted by any test either

- GIVEN a client whose contract turned churned yesterday
- WHEN an account manager opens the Clients list and chooses the At risk filter
- THEN the client is listed with risk high
- AND ClientDetail shows the reason churned contract with a link to that contract
@e2e exclude covered by ClientRiskServiceTest::testContractSignals (phpunit): a contract churned within the last 90 days adds 40 points under the reason contract-churned and names that contract's id (one churned 120 days ago does not count), and with an expiring contract the client scores 70, level high. The test reads the service's result; the At risk filter on the Clients list and the reason with its link on ClientDetail are not asserted, and the scenario's churned yesterday contract alone scores 40.

#### Scenario: A quiet, happy client stays low
@e2e exclude covered by tests/Unit/Service/ClientRiskServiceTest.php::testAQuietHappyClientIsLow and ::testAQuietHappyClientAlreadyLowIsNotRewritten (phpunit, run green locally; mutation-checked)

- GIVEN a client with an active contract, no complaints and a contact moment last week
- WHEN the daily recompute runs
- THEN the client's risk is low and its record is not rewritten

### Requirement: A client's history can be summarised on request (REQ-CIN-002)

ClientDetail SHALL show a History summary card and SHALL offer Summarise when
hermiq is available. The summary SHALL be written from the records of the last
90 days that the viewer may read, SHALL say how many records it read and when it
was written, and SHALL NOT be stored. Without hermiq the card SHALL still be
shown, without the Summarise button, with a line saying that summarising is not
available.

#### Scenario: An account manager prepares a call
@e2e exclude covered for the written summary by ClientHistorySummaryServiceTest::testSummaryIsWrittenFromTheWindowNewestFirst (phpunit): the records of the window (a note, a lead, contact moments and a complaint, none older than 90 days and none of another client) go to the model newest first, and the answer carries the summary, the number of records read (4) and the time it was written. The card on ClientDetail showing that answer after Summarise is not asserted by a test yet

- GIVEN an account manager on ClientDetail of a client with twelve contact moments and two open tickets this quarter
- WHEN they press Summarise
- THEN the card shows a few sentences about those contacts and tickets
- AND it says it read 14 records and the time it was written
@e2e exclude covered by ClientHistorySummaryServiceTest::testSummaryIsWrittenFromTheWindowNewestFirst (phpunit): with hermiq available the client's tickets, leads and notes of the window go to the model newest first, other clients' and older records stay out, and the answer carries the summary, recordsRead and generatedAt. The test uses four records, not the scenario's fourteen, and the card and the Summarise button are not asserted.

#### Scenario: Records the viewer cannot read stay out
@e2e exclude covered by ClientHistorySummaryServiceTest::testRecordsAreReadAsTheViewer (phpunit): the ticket and lead reads of the summary run with rbac and multitenancy on, as the viewer, so a record the viewer may not read never reaches the summary.

- GIVEN a complaint ticket on the client that the viewer is not allowed to read
- WHEN the viewer presses Summarise
- THEN the summary does not mention that complaint

#### Scenario: Without hermiq the card says summarising is not available
@e2e exclude covered by tests/vitest/clientSectionsRendered.spec.js 'says summarising needs hermiq when it is not available' (vitest): when the availability check says no, the History summary card shows the not-available line and no Summarise button

- GIVEN a Nextcloud where hermiq is not installed
- WHEN an account manager opens ClientDetail
- THEN the History summary card is shown without a Summarise button
- AND it says that summarising is not available
