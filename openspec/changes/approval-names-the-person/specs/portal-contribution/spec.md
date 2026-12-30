## ADDED Requirements

### Requirement: The approval names the person who gave it

When an organisation approves a request that waits for it, the approval message filed under the request SHALL carry the name of the person who agreed in `reporterName`. The name SHALL be that of the client's contact whose `portalSubject` equals the verified portal subject reference of the caller; when no contact of that client carries it, the request's own `reporterName`; when neither is known, the message SHALL carry no `reporterName` and the approval SHALL still be recorded. A contact of another client SHALL never name the approval.

#### Scenario: The agreement names the person
@e2e exclude covered by PortalTicketApprovalTest::testTheContactLinkedToThePortalSubjectNamesTheAgreement (phpunit): the approval message names the client's contact whose portalSubject is the caller's subject, ahead of the request's reporter.

- **GIVEN** a request of Gemeente Zuiddrecht that waits for the client
- **AND** Fatima's portal account is linked to a contact person of Gemeente Zuiddrecht
- **WHEN** Fatima chooses "Akkoord geven" on it in the portal
- **THEN** the approval message in the ticket's conversation carries her name in `reporterName`, next to the moment it already records

#### Scenario: No name is known
@e2e exclude covered by PortalTicketApprovalTest::testAnUnresolvedNameStillRecordsTheApproval (phpunit): with no linked contact and no reporter the approval is still recorded, without reporterName.

- **GIVEN** a portal account whose name cannot be resolved
- **WHEN** it agrees to a request
- **THEN** the approval is still recorded, without a name, as today
