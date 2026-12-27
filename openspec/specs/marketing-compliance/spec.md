---
status: in-progress
---

# marketing-compliance Specification

**OpenSpec changes**:
- `marketing-lists-and-double-opt-in` (in progress) — a ConsentRecord may be scoped to a mailing list through `listId`, a confirmed subscription is consent for its own list, and `soft-opt-in` joins the lawful bases that permit a send, but only with the objection recorded. See [marketing-lists](../marketing-lists/spec.md).

## Purpose
Enforces lawful-basis consent and anti-spam rules before a marketing blast can be sent. Blocks sends to contacts that lack a consent record for the target channel, requires an unsubscribe token and physical-address block on email templates, and propagates consent withdrawals from unsubscribes and hard bounces so queued deliveries are skipped.
## Requirements
### Requirement: Blast Cannot Send Without Lawful Basis


A Blast SHALL NOT be sent to any Contact that lacks a ConsentRecord for the
target channel with lawful-basis set. The system SHALL block the send and
offer remediation options.

A ConsentRecord MAY be scoped to a mailing list through `listId`. A list-scoped
record gates sends to that list only; a record with no `listId` remains the
channel-wide record and is the one consulted when a Blast targets a Segment. A
confirmed subscription SHALL be consent for its own list, and `soft-opt-in`
SHALL join `consent`, `legitimate-interest` and `contract` as a lawful basis
that permits a send.

#### Scenario: Send blocked with missing consent list

@e2e exclude covered by ComplianceServiceTest::testCheckSegmentComplianceMissingContacts and BlastServiceTest::testSendBlastFailsClosedWhenComplianceUnavailable (phpunit): members without an email ConsentRecord are listed in missingConsent with compliant false, and a send with a recipient lacking consent is skipped, queues nothing and leaves the Blast in draft; the two are separate tests, not one chain.

- **GIVEN** a Segment matching 1,000 Contacts of which 12 have no ConsentRecord for the email channel
- **WHEN** compliance is checked for a send
- **THEN** `ComplianceService.checkSegmentCompliance()` SHALL report the 12 missing contact IDs and `compliant: false`
- **AND** the send SHALL be blocked while the Blast remains in draft status

#### Scenario: Imported contacts do not satisfy consent

- **GIVEN** Contacts bulk-imported with consentSource = "imported"
- **WHEN** compliance is checked
- **THEN** lawful-basis "imported" SHALL NOT satisfy consent gating
- **AND** the audit log SHALL note that "imported" does not permit marketing sends

@e2e exclude covered by tests/Unit/Service/ComplianceServiceTest.php::testAnImportedBasisIsRefusedAndTheBlockIsLogged (phpunit): an "imported" ConsentRecord gives no consent and the audit log line says "imported" does not permit marketing sends; testCheckSegmentComplianceMissingContacts reports the imported contact as missing consent

#### Scenario: A list-scoped record does not open the channel

@e2e exclude both halves are return values of `hasConsentForChannel()` and `hasConsentForList()` against a ConsentRecord read straight out of the register; no pipelinq screen renders either answer. Asserted by tests/Unit/Service/ComplianceServiceTest.php (testListScopeAndChannelScopeDoNotLeakIntoEachOther, testHasConsentForListConfirmedSubscription).

- **GIVEN** a Contact whose only ConsentRecord carries a `listId`
- **WHEN** `hasConsentForChannel(contactId, "email")` is called with no list named
- **THEN** it SHALL return false, because the channel-wide record does not exist
- **AND** `hasConsentForList(contactId, listId, "email")` SHALL return true

### Requirement: Unsubscribe Footer Enforced on Email Templates

Every email CampaignTemplate SHALL contain the unsubscribe token
`{{unsubscribe_link}}` and SHALL carry the sender's physical address in
`footerOverride`. Save SHALL be rejected if either is missing.

The address tokens `{{physical_address}}`, `{{sender_address}}`,
`{{company_address}}` and `{{address_block}}` only mark where the address goes;
they hold no address themselves, so a token without a `footerOverride` does
not satisfy the rule. `PhysicalAddressRenderer::render()` puts the address
into the mail, and both the send path (`MailTransportService`) and the
template preview (`GET /api/templates/{id}/preview`) call it, so the preview
shows what sends.

#### Scenario: Save rejected if unsubscribe token missing

@e2e exclude covered by ComplianceServiceTest::testValidateTemplateRejectsEmailWithoutUnsubscribeToken and ComplianceTemplatesTest::testCreateTemplateRefusesInvalidInput (phpunit): an email body without `{{unsubscribe_link}}` returns an error naming the token, and a create with that body stores nothing; accepting such a body fails both.

- **GIVEN** a CampaignTemplate with channel = "email" whose bodyHtml lacks `{{unsubscribe_link}}`
- **WHEN** `ComplianceService.validateTemplate()` runs
- **THEN** it SHALL return an error requiring the `{{unsubscribe_link}}` token and the template SHALL NOT be persisted


#### Scenario: Save rejected if physical address missing

@e2e exclude covered by ComplianceServiceTest::testValidateTemplateRejectsEmailWithoutAddress and testValidateTemplateRejectsAddressTokenWithoutFooter (phpunit): an email with the unsubscribe token and an empty footerOverride returns the physical-address error, with or without an address token in the body.

- **GIVEN** a CampaignTemplate with channel = "email" containing `{{unsubscribe_link}}` but an empty `footerOverride`, with or without an address token in the body
- **WHEN** `validateTemplate()` runs
- **THEN** it SHALL return a CAN-SPAM physical-address error


#### Scenario: The physical address renders where the template marks it

@e2e exclude the address lands in the mail a transport sends, which no browser run can read back (the CI instance installs no mail capture). tests/Unit/Service/Marketing/MailTransportServiceTest.php (testSendOneDeliveryRendersThePhysicalAddress) asserts the sent bodies, and tests/Unit/Service/ComplianceServiceTest.php (testRenderPhysicalAddressReplacesTokens, testRenderPhysicalAddressAppendsOrLeavesAlone) the placement rules.

- **GIVEN** an email CampaignTemplate with a `footerOverride`
- **WHEN** a mail is rendered from it, for sending or for the preview
- **THEN** every address token in a body SHALL be replaced by the address, HTML-escaped with its line breaks kept in the HTML body
- **AND** a body without a token SHALL get the address as a closing paragraph, inside `</body>` when the body is a full HTML document, and after a blank line in the plain-text body

#### Scenario: SMS templates do not require unsubscribe footer

- **GIVEN** a CampaignTemplate with channel = "sms"
- **WHEN** `validateTemplate()` runs
- **THEN** the unsubscribe-token and physical-address validations SHALL NOT apply

@e2e exclude covered by ComplianceServiceTest::testValidateTemplateAcceptsSmsRegardlessOfTokens (phpunit): an sms template with no unsubscribe token and no address validates to null; removing the early return for non-email channels makes it fail with the email footer error.

### Requirement: Consent Withdrawal Propagates

@e2e exclude withdrawal arrives over a provider webhook (`POST /api/blast-webhooks/{sendgrid,ses,twilio}`, signature-verified) and its effect is a ConsentRecord field plus a status flip on already-queued BlastDelivery rows — none of which any pipelinq screen renders, and there is no UI affordance that withdraws consent. Asserted by tests/Unit/Service/ComplianceServiceTest.php (testRecordConsentWithdrawalUpdatesRecordAndTransitionsDeliveries, testRecordConsentWithdrawalKeepsFirstWithdrawalTimestamp, testRecordConsentWithdrawalCreatesAuditLedgerWhenNoRecordExists, testHasConsentForChannelWithdrawnConsent, testHasConsentForChannelActiveConsent, testHasConsentForChannelNoRecordReturnsFalse) and end to end by tests/Integration/BlastWorkflowTest.php (testWithdrawalTransitionsQueuedDeliveriesEndToEnd).

When an unsubscribe or hard bounce occurs, the system SHALL withdraw the
ConsentRecord via `recordConsentWithdrawal()` and cause queued deliveries
for that contact to be skipped.

#### Scenario: Withdrawal updates consent and skips queued deliveries

- **GIVEN** a ConsentRecord for a Contact's email channel
- **WHEN** `recordConsentWithdrawal(contactId, "email", "user-unsubscribed")` is called
- **THEN** the ConsentRecord SHALL have `withdrawnAt` set and `withdrawnReason = "user-unsubscribed"`
- **AND** queued BlastDelivery rows for that Contact SHALL be transitioned to "unsubscribed-before-send"

@e2e exclude covered by tests/Unit/Service/ComplianceServiceTest.php::testRecordConsentWithdrawalUpdatesRecordAndTransitionsDeliveries (phpunit): the ConsentRecord gets withdrawnAt and withdrawnReason user-unsubscribed, and the contact's queued BlastDelivery becomes unsubscribed-before-send (sent rows and other contacts untouched)

#### Scenario: hasConsentForChannel reflects withdrawal

- **GIVEN** a Contact whose email ConsentRecord has `withdrawnAt` set
- **WHEN** `hasConsentForChannel(contactId, "email")` is called
- **THEN** it SHALL return false

@e2e exclude covered by tests/Unit/Service/ComplianceServiceTest.php::testHasConsentForChannelWithdrawnConsent (phpunit): an email ConsentRecord with withdrawnAt set makes hasConsentForChannel() return false

### Requirement: Soft Opt-In Is Only Consent With the Objection Recorded

A ConsentRecord with lawful basis `soft-opt-in` SHALL carry evidence stating that an objection was offered and when. A record that claims `soft-opt-in` without that evidence SHALL NOT satisfy consent gating, and the audit log SHALL name the missing evidence.

#### Scenario: Soft opt-in without evidence does not permit a send


- **GIVEN** a ConsentRecord with lawful basis `soft-opt-in` and no `evidence.objectionOffered`
- **WHEN** consent is checked for that contact and list
- **THEN** it SHALL return false
- **AND** the audit log SHALL note that soft opt-in needs the objection recorded

@e2e exclude covered by tests/Unit/Service/ComplianceServiceTest.php::testASoftOptInWithoutTheObjectionIsRefusedAndLogged (phpunit): a soft-opt-in record without evidence.objectionOffered gives no list consent and the audit log line says soft opt-in needs the objection recorded

#### Scenario: Soft opt-in with evidence permits a send


- **GIVEN** a ConsentRecord with lawful basis `soft-opt-in` whose evidence records the objection offered and its date
- **WHEN** consent is checked for that contact and list
- **THEN** it SHALL return true

@e2e exclude covered by tests/Unit/Service/ComplianceServiceTest.php::testSoftOptInBasisSatisfiesConsentOnlyWithEvidence (phpunit): a soft-opt-in record whose evidence records objectionOffered and its date gives list consent (true)
