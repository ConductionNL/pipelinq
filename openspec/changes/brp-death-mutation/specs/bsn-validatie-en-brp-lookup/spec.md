## MODIFIED Requirements

### Requirement: Configureerbare retentie en Right-to-be-forgotten (REQ-BSN-008)

The system SHALL delete BRP data after a configurable retention period and on an erasure request, keeping the audit records pseudonymised.

#### Scenario: Overlijden geregistreerd in BRP (REQ-BSN-008-03)
- GIVEN the HaalCentraal mutation feed reports a death for BSN `123456782`
- WHEN the webhook is processed
- THEN the contact is marked with `deceasedOn: {date}` and `doNotContact: true`
- AND every automated send to that contact is refused with reason `deceased`
- AND after `brp.deceased_retention_days` (default 365) the daily BrpRetentionJob deletes the BRP person and the contact
- @e2e exclude an inbound webhook and a background job with no screen; proven by BrpMutationWebhookListenerTest, BrpDeathRecorderTest, ComplianceDeceasedGateTest, DeceasedContactCheckTest and BrpRetentionJobTest::testDeletesTheContactOfADeceasedPerson (phpunit)
