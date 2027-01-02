## MODIFIED Requirements

### Requirement: REQ-BSN-008-02 Erasure pseudonymises the audit trail

A BSN erasure MUST NOT be reported as done while its audit records can still be traced back to the BSN.

#### Scenario: A failed pseudonymisation is reported
@e2e exclude a server-side erasure with no screen of its own; tests/Unit/Service/DataDeletionServiceTest.php::testEraseBsnDataReportsAFailedPseudonymisation

- **GIVEN** a granted AVG art. 17 request for a BSN
- **WHEN** the BRP person and opt-out rows are deleted but saving an audit record under the pseudonym fails
- **THEN** `DataDeletionService::eraseBsnData` MUST throw and log the failure, and MUST NOT log a completed line

#### Scenario: No pseudonym secret configured
@e2e exclude a server-side erasure with no screen of its own; tests/Unit/Service/BsnErasureTest.php::testAMissingPseudonymSecretRefusesTheErasureBeforeAnyDelete

- **GIVEN** no `brp.pseudonym_secret` is configured
- **WHEN** a BSN erasure runs
- **THEN** the erasure MUST be refused with a message naming the missing setting, before any row is deleted
