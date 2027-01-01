# consent-in-integriq Specification

## Purpose
Keeps integriq's consent log a record of real checks. When pipelinq only shows a contact's consent state it asks integriq as a probe, which writes no log row; an ask that comes before a send is never a probe.

## Requirements

### Requirement: latestState() asks integriq as a probe (REQ-CII-007)

pipelinq MUST ask integriq with `probe: true` when it only shows a consent state, as `ConsentService::latestState()` does. pipelinq MUST NOT pass `probe` on any ask that comes before a send.

#### Scenario: Showing a contact's SMS consent writes no log row
@e2e exclude covered by ConsentServiceTest::testLatestStateAsksAsAProbe (phpunit, against the integriq double): with the store on integriq and the contact opted out of SMS, latestState() answers `opted-out` and its ask is a probe, which integriq does not log; asking as a normal decision instead of a probe fails it.

- **GIVEN** the consent store is integriq and the contact opted out of SMS
- **WHEN** a user opens the contact's messaging consent
- **THEN** pipelinq shows `opted-out`
- **AND** integriq's opt-out log has no new entry

#### Scenario: A send is still logged
@e2e exclude covered by ConsentServiceTest::testLatestStateAsksAsAProbe (phpunit, against the integriq double): after the state is shown, canSend() for the same contact and SMS is refused and its ask is not a probe, so integriq logs it; marking the send as a probe would fail the second assertion.

- **GIVEN** the same contact
- **WHEN** pipelinq checks whether it may send an SMS
- **THEN** the ask is not a probe
- **AND** integriq's opt-out log gains a `suppressed` entry

### Requirement: A soft delete erases the contact in integriq (REQ-CII-008)

When OpenRegister moves a contact or client into the trash, pipelinq MUST run the erasure of REQ-CII-005 at that moment, not only when the trash is purged. OpenRegister reports the soft delete as an `ObjectUpdatedEvent` whose new object carries deletion metadata and whose old object does not. The purge MUST still run the erasure and MUST change nothing more when the soft delete already did. An ordinary edit, a restore and an edit inside the trash MUST NOT erase. A restore does not bring back the contact link or the evidence. Approved by Ruben on 2026-10-07.

#### Scenario: A soft delete erases the contact link and the evidence
@e2e exclude covered by ContactErasedOnSoftDeleteTest::testASoftDeleteErasesTheContactAndKeepsTheOptOut (phpunit): a soft delete sends erase-contact to integriq, the row stays opted-out with contactRef and evidence cleared, and pipelinq's consent history for the contact is deleted.

- **GIVEN** a contact who opted out of email, with a contact link and evidence in integriq
- **WHEN** the contact is deleted through the OpenRegister API
- **THEN** integriq keeps the opt-out and clears the contact link and the evidence
- **AND** pipelinq's consent history for the contact is deleted

#### Scenario: The purge after a soft delete changes nothing more
@e2e exclude covered by ContactErasedOnSoftDeleteTest::testThePurgeAfterASoftDeleteChangesNothingMore (phpunit): after a soft delete the purge event leaves the integriq rows and the consent history records unchanged.

- **GIVEN** a contact that was soft deleted and erased
- **WHEN** the trash is purged
- **THEN** no integriq row and no pipelinq record changes

#### Scenario: A restore does not erase and does not bring the evidence back
@e2e exclude covered by ContactErasedOnSoftDeleteTest::testARestoreAfterASoftDeleteBringsNothingBack (phpunit): after a soft delete, the restore sends nothing to integriq and deletes no more pipelinq history, and the integriq row stays opted-out with no contact link and no evidence

- **GIVEN** a soft deleted contact
- **WHEN** it is restored
- **THEN** pipelinq erases nothing more and integriq still holds the opt-out without a contact link or evidence

### Requirement: pipelinq's consent records are migrated into integriq once (REQ-CII-001)

On upgrade, pipelinq MUST migrate every `messagingConsentRecord` and `consentRecord` into integriq through `OptOutChangeRequestedEvent`, with the pipelinq object UUID as `legacyRef`. It MUST follow the mapping in ConductionNL/hydra `openspec/changes/archive/2026-11-28-opt-out-before-send/design.md` section 7. Withdrawals for `bounce-hard` and `bounce-soft-x5` MUST NOT be migrated. A second run MUST write nothing new. pipelinq MUST switch `consent.store` to `integriq` only when no record was refused. Feature tier: V1. This implements hydra REQ-CMO-007. Approved by Ruben on 2026-10-05.

#### Scenario: A STOP from before the migration is honoured by other apps

- **GIVEN** a contact whose latest `messagingConsentRecord` on `sms` is `opted-out`
- **WHEN** the migration runs
- **THEN** integriq holds an `opted-out` row for the contact's number on `sms`
- **AND** a later SMS from integriq to that number is refused
- @e2e exclude repair step path, covered by PHPUnit

#### Scenario: A list consent is migrated as a list consent

- **GIVEN** a `consentRecord` with `listId` `nieuws`, lawful basis `consent`, not withdrawn
- **WHEN** the migration runs
- **THEN** integriq holds an `opted-in` row with scope `list` and ref `nieuws`
- @e2e exclude repair step path, covered by PHPUnit

#### Scenario: A bounce stays in pipelinq

- **GIVEN** a `consentRecord` withdrawn with reason `bounce-hard`
- **WHEN** the migration runs
- **THEN** integriq gains no row for it
- **AND** pipelinq still excludes the contact from email blasts
- @e2e exclude repair step path, covered by PHPUnit

#### Scenario: The migration runs twice

- **GIVEN** the migration ran and the flag reads `integriq`
- **WHEN** it runs again
- **THEN** integriq's table gains no rows
- @e2e exclude repair step path, covered by PHPUnit

#### Scenario: integriq is missing at upgrade
@e2e exclude covered by MigrateConsentToIntegriqTest::testIntegriqMissingMigratesNothingAndKeepsTheFlag (phpunit): without integriq the repair step migrates no rows and leaves consent.store unset, so pipelinq stays the store.

- **GIVEN** an instance without integriq
- **WHEN** pipelinq upgrades
- **THEN** nothing is migrated and `consent.store` stays `pipelinq`

### Requirement: pipelinq asks integriq before every non-exempt message (REQ-CII-002)

After the cutover, pipelinq MUST decide every SMS, WhatsApp message, blast, journey send, appointment mail and Berichtenbox email fallback through `OutboundSendDecisionRequestedEvent`. A marketing send MUST set `requiresConsent`. A WhatsApp business-initiated send MUST set `requiresConsent`. An appointment mail MUST use category `reminder`. Dunning suppression MUST still apply after integriq allows a promotional send. Without an answer from integriq, pipelinq MUST refuse the message with `authority-unavailable` and MUST log the refusal. A decision whose `send` is not a boolean counts as no answer. The exempt categories `besluit`, `statutory`, `account` and `security` MUST still be sent without an answer, without an unsubscribe link, as hydra REQ-CMO-003 and REQ-CMO-005 fix them. An answer inside a conversation the contact started MUST be sent as `reply` with the inbound message as `inReplyTo`, and an opt-out MUST NOT stop it.

#### Scenario: A blast skips a contact who opted out elsewhere

- **GIVEN** a contact who followed a dossiq case mail's unsubscribe link with "stop everything"
- **AND** the contact has a marketing consent in integriq
- **WHEN** pipelinq resolves a blast audience that includes the contact
- **THEN** the contact is not in the audience
@e2e exclude covered by ComplianceIntegriqTest::testABlastSkipsAContactWhoStoppedEverythingElsewhere (phpunit): with an instance-wide opt-out held in integriq the segment check lists that contact as missing consent and keeps the other one with an unsubscribe link, so the blast leaves the first out (mutation-checked on the decision test); the dossiq source of the opt-out is a seeded row in the test

#### Scenario: An appointment reminder to an opted-out contact is not sent

- **GIVEN** a contact with an instance-wide opt-out in integriq
- **WHEN** the reminder job runs for the contact's booking
- **THEN** no mail is sent
- **AND** the booking shows the reminder as not sent, with the reason
- @e2e exclude background job path, covered by PHPUnit

#### Scenario: A password reset is still sent without integriq
@e2e exclude covered by IntegriqConsentClientTest::testAbsentIntegriqRefusesNonExemptAndPassesAccount (phpunit): without integriq an account message (password reset) is allowed to send while non-exempt categories are refused.

- **GIVEN** an instance without integriq
- **WHEN** a portal user asks for a password reset
- **THEN** the mail is sent

#### Scenario: A malformed answer lets an exempt message go without a link
@e2e exclude covered by IntegriqConsentMalformedAnswerTest::testAMalformedSendLetsAnExemptMessageGoWithoutALink (phpunit): a text 'true' send for a besluit email sends without an unsubscribe link and logs authority-unavailable.

- **GIVEN** integriq answers a `besluit` email with `send` set to the text `true`
- **WHEN** pipelinq checks the send
- **THEN** the mail is sent without an unsubscribe link
- **AND** pipelinq logs the answer as `authority-unavailable`

#### Scenario: A malformed answer refuses a non-exempt message
@e2e exclude covered by IntegriqConsentMalformedAnswerTest::testAMalformedSendIsRefusedAsUnavailable (phpunit): a send of 1 for a marketing email is refused with authority-unavailable, no link, and one warning naming the channel and category.

- **GIVEN** integriq answers a `marketing` email with `send` set to `1`
- **WHEN** pipelinq checks the send
- **THEN** the send is refused with `authority-unavailable` and no unsubscribe link
- **AND** pipelinq logs the refusal with the category and the channel

#### Scenario: A late payer is still suppressed

- **GIVEN** integriq allows a promotional email to a contact
- **AND** the contact is in a suppressing dunning state
- **WHEN** pipelinq checks the send
- **THEN** the send is refused with `suppressed_dunning`
@e2e exclude covered by ComplianceIntegriqTest::testALatePayerIsStillSuppressedAfterIntegriqAllows (phpunit)

### Requirement: pipelinq writes every wish to integriq (REQ-CII-003)

After the cutover, every opt-out and consent pipelinq records MUST go to integriq through `OptOutChangeRequestedEvent`. This covers STOP and START keywords, the consent buttons on a contact, a confirmed list subscription, the preference centre and a withdrawal by unsubscribe, complaint or admin removal. pipelinq MUST NOT write `messagingConsentRecord` or `consentRecord` objects after the cutover, except as a fallback when integriq refuses a write. A fallback write MUST be replayed to integriq.

#### Scenario: STOP by SMS reaches integriq
@e2e exclude covered by MessagingOptOutWiringTest::testStopBySmsReachesIntegriqAndWritesNoPipelinqRecord (phpunit): an SMS STOP leaves integriq one opted-out sms row with source keyword-stop and no messagingConsentRecord in pipelinq.

- **WHEN** a contact sends `STOP` to pipelinq's SMS number
- **THEN** integriq holds an `opted-out` row for that number on `sms` with source `keyword-stop`
- **AND** pipelinq wrote no `messagingConsentRecord`

#### Scenario: A one-click list unsubscribe reaches integriq
@e2e exclude covered by tests/Unit/Service/ComplianceIntegriqTest.php::testAListUnsubscribeReachesIntegriqAsAListOptOut (phpunit)

- **WHEN** a mail provider posts to pipelinq's list unsubscribe URL
- **THEN** integriq holds an `opted-out` row with scope `list` for that address and list

#### Scenario: A STOP is not lost when integriq refuses
@e2e exclude covered by ConsentServiceTest::testARefusedStopIsKeptAndReplayed (phpunit): a STOP integriq refuses is stored opted-out in pipelinq and replayPending later hands it to integriq.

- **GIVEN** integriq refuses a write
- **WHEN** a contact sends `STOP`
- **THEN** pipelinq writes the opt-out to its own store
- **AND** a background job replays it to integriq when integriq answers again

### Requirement: Every non-exempt pipelinq mail carries an unsubscribe link (REQ-CII-004)

A segment blast, an appointment mail and a fallback mail MUST carry integriq's unsubscribe link in the body. A list blast MUST keep pipelinq's own list link, whose POST writes to integriq. Every such mail MUST carry `List-Unsubscribe` and `List-Unsubscribe-Post` when the transport can set headers.

#### Scenario: A segment blast has a link

- **WHEN** pipelinq sends a segment blast email
- **THEN** `{{unsubscribe_link}}` resolves to integriq's link and is not empty
@e2e exclude covered by SegmentBlastUnsubscribeTest::testASegmentBlastHasIntegriqsLinkInTheBodyAndTheHeaders (phpunit): the member of the blast carries integriq's unsubscribe URL (mutation-checked on BlastService)

#### Scenario: An answer in the contact's own conversation is sent
@e2e exclude covered by MessagingOptOutWiringTest::testAWhatsAppAnswerInsideTheSessionIsSentAsReply (phpunit): with a whatsapp channel opt-out and an inbound message inside the session, the agent's answer is sent with category reply.

- **GIVEN** a contact with a channel opt-out on `whatsapp`
- **AND** the contact sent a WhatsApp question within the session window
- **WHEN** an agent answers that question
- **THEN** the answer is sent as `reply`

### Requirement: Contact erasure keeps the opt-out in integriq (REQ-CII-005)

When a contact is erased, pipelinq MUST dispatch `OptOutChangeRequestedEvent` with state `erase-contact` and the contact UUID. pipelinq MUST NOT ask integriq to delete the opt-out. integriq keeps the address and the state and drops the contact link and the evidence. Approved by Ruben on 2026-10-05.

#### Scenario: An erased contact is still not mailed
@e2e exclude covered by ClientManagementIntegrationTest::testAnErasedContactIsStillNotMailed (phpunit): after the contact is erased the opt-out stays on its address, and a new contact with the same address gets a refused service mail with code opted-out; skipping the erasure handler fails it.

- **GIVEN** a contact who opted out of email and is then erased
- **WHEN** a new contact is created later with the same email address
- **THEN** a `service` email to that address is refused with `opted-out`

### Requirement: latestState() is derived from integriq's decision (REQ-CII-006)

After the cutover, `ConsentService::latestState()` MUST derive the state from `OutboundSendDecisionRequestedEvent`. A refusal with code `opted-out` MUST read as `opted-out`. A decision where a consent matched MUST read as `opted-in`. Every other answer MUST read as `unknown`. pipelinq MUST NOT use a separate integriq event for this. Approved by Ruben on 2026-10-05.

#### Scenario: An opt-out reads as opted-out
@e2e exclude covered by ConsentServiceTest::testLatestStateIsDerivedFromTheDecision (phpunit): with an opted-out sms row in integriq latestState('contact-1', 'sms') reads opted-out.

- **GIVEN** integriq holds an `opted-out` row for the contact's number on `sms`
- **WHEN** the contact page asks `latestState()` for `sms`
- **THEN** it reads `opted-out`

#### Scenario: A matching consent reads as opted-in
@e2e exclude covered by ConsentServiceTest::testLatestStateIsDerivedFromTheDecision (phpunit): with an opted-in whatsapp row in integriq latestState('contact-1', 'whatsapp') reads opted-in; reading a send-allowed decision as anything else fails it

- **GIVEN** integriq holds an `opted-in` row for the contact's number on `whatsapp`
- **WHEN** the contact page asks `latestState()` for `whatsapp`
- **THEN** it reads `opted-in`

#### Scenario: No row reads as unknown
@e2e exclude covered by ConsentServiceTest::testLatestStateIsDerivedFromTheDecision (phpunit): with no integriq row latestState('contact-1', 'sms') reads unknown.

- **GIVEN** integriq holds no row for the contact's number on `sms`
- **WHEN** the contact page asks `latestState()` for `sms`
- **THEN** it reads `unknown`
