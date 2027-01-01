# whatsapp-sms-channel-adapter Specification

## Purpose

WhatsApp and SMS as channels for the contact centre: template and session messages, inbound routing, a provider abstraction for SMS, opt-in and opt-out, a monthly send budget, cost capture, media and conversation threading. Synced from the archived change `2026-06-14-whatsapp-sms-channel-adapter`.

## Requirements

### Requirement: WhatsApp template message send (REQ-WSA-001)

The adapter MUST be able to send an approved WhatsApp HSM (Highly Structured Message) to a recipient regardless of session state, populating placeholder variables from a parameter array.

#### Scenario: WhatsApp template message send, case 1
@e2e exclude covered by WhatsAppAdapterSendGoldenTest::testGolden (phpunit): the case 'success, no audit service' calls WhatsAppProviderClient::sendTemplate and saves a channelMessage with templateId, externalMessageId and deliveryStatus queued

- GIVEN an approved template `afspraak_bevestiging_nl` with body "Beste {{1}}, uw afspraak op {{2}} om {{3}} is bevestigd"
- WHEN the adapter is called with parameters `["Jan", "vrijdag 5 juli", "14:00"]`
- THEN the message MUST be sent via the configured provider and a `message` record MUST be created with `templateId`, `externalMessageId`, and `deliveryStatus: queued`.

#### Scenario: WhatsApp template message send, case 2
@e2e exclude covered by WhatsAppAdapterTest::testSendRefusesPendingTemplate (phpunit): a pending and a rejected template are refused with templateNotApproved and the provider client's sendTemplate and sendFreeForm are never called; MessagingService answers that as template-invalid with the reason, the HTTP 422 mapping is not asserted here

- GIVEN a template with status `pending` or `rejected`
- WHEN the adapter is asked to send it
- THEN the API MUST return a 422 with `templateNotApproved` and no provider call MUST be made.

#### Scenario: WhatsApp template message send, case 3
@e2e exclude covered by WhatsAppAdapterTest::testSendTemplateWithMismatchedParameters (phpunit): a 3-placeholder template sent with 2 parameters answers templateParameterMismatch with expected 3 and given 2

- GIVEN the number of provided parameters does not match the placeholder count in the template body
- WHEN the send is attempted
- THEN the adapter MUST refuse with `templateParameterMismatch` listing expected and given counts.

### Requirement: 24-hour session-message window enforcement (REQ-WSA-002)

The adapter MUST track the WhatsApp 24-hour customer-service window per contact and refuse free-form (non-template) sends outside it.

#### Scenario: 24-hour session-message window enforcement, case 1

- GIVEN a contact replied inbound at 10:00 today
- WHEN the adapter sends a free-form message at 12:00 the same day
- THEN the send MUST succeed and `windowExpiresAt` on the new message MUST be 10:00 next day.

#### Scenario: 24-hour session-message window enforcement, case 2
@e2e exclude covered in part by tests/Unit/Service/WhatsAppAdapterTest.php::testAFreeFormSendThirtyHoursAfterTheLastInboundIsRefusedWithoutReachingAProvider (phpunit): a free-form send 30 hours after the last inbound is refused as `sessionWindowExpired` and no provider is asked to send. Not asserted: the 409 status and the one-click template flow; MessagingService passes the refusal on as `template-required`, not as a 409 (a wording gap for the spec or the API)

- GIVEN the last inbound from a contact was 30 hours ago
- WHEN the adapter sends a free-form message
- THEN the API MUST return a 409 with `sessionWindowExpired` and suggest sending a template; the agent UI MUST surface a one-click "open with template" flow.

#### Scenario: 24-hour session-message window enforcement, case 3
@e2e exclude covered by WhatsAppAdapterTest::testSendFreeFormNoSessionRefused and MessagingServiceTest::testSendWhatsAppSessionExpiredMapsTemplateRequired (phpunit): a free-form send to a contact with no inbound is refused as sessionWindowExpired, which the send API answers as template-required

- GIVEN the contact has no inbound messages on record at all
- WHEN the first outbound is attempted
- THEN the adapter MUST require a template (no session exists yet).

### Requirement: Inbound webhook routing to KCC (REQ-WSA-003)

Provider webhooks (Meta `messages` event, Twilio inbound SMS, MessageBird inbound) MUST be verified by signature, normalised to the internal `message` shape, attached to the correct conversation, and routed into the KCC queue using the same rules as email and web-form.

#### Scenario: Inbound webhook routing to KCC, case 1

- GIVEN a Meta webhook arrives with a valid `X-Hub-Signature-256` matching the provider's `webhookSecret`
- WHEN the adapter receives it
- THEN the message MUST be persisted, attached to (or used to open) the conversation for that phone number, and a `MessageReceivedEvent` MUST fire.

#### Scenario: Inbound webhook routing to KCC, case 2

- GIVEN an inbound message arrives with an invalid signature
- WHEN the adapter receives it
- THEN the request MUST be rejected with 401, logged with the source IP, and not persisted.

#### Scenario: Inbound webhook routing to KCC, case 3

- GIVEN an inbound message is the first from a previously unknown phone number
- WHEN the adapter processes it
- THEN a placeholder contact MUST be created in `client-management` and the conversation MUST land in the unassigned queue with channel `whatsapp` so the KCC routing rules can pick it up.

### Requirement: SMS provider abstraction (REQ-WSA-004)

The SMS adapter MUST accept a single `send(to, body, providerHint?)` interface and resolve the actual provider via the tenant's active `channel_provider` rows, with failover to lower-priority providers on transient errors.

#### Scenario: SMS provider abstraction, case 1
@e2e exclude covered by SmsAdapterTest::testSendFailsOverOnTransient (phpunit): a transient error from the first provider fails over to the second within the same send, which answers sent with the second provider's vendor and message id

- GIVEN a tenant has MessageBird (priority 1) and Twilio (priority 2) configured
- WHEN MessageBird returns a 5xx
- THEN the adapter MUST retry on Twilio within the same call and surface success to the caller without exposing the failover.

#### Scenario: SMS provider abstraction, case 2
@e2e exclude covered by SmsAdapterSendGoldenTest::testGolden (phpunit), case 'all transient': after both providers answer transient errors the send answers failed with 'all SMS providers returned transient errors', saves an outbound channelMessage with deliveryStatus failed and that error in its metadata in the contact's SMS conversation, and sends the admin the messaging_sms_send_failed notification; SmsAdapterTest::testSendAllProvidersTransientPersistsFailedAndAlerts asserts the failed status and the one notification.

- GIVEN both providers return 5xx
- WHEN the adapter exhausts retries
- THEN the `message` row MUST be persisted with `deliveryStatus: failed` in the contact's SMS conversation, carrying the error "all SMS providers returned transient errors" in its metadata, and a `messaging_sms_send_failed` notification MUST go to the tenant administrator.

#### Scenario: SMS provider abstraction, case 3
@e2e exclude covered by SmsAdapterTest::testSendProviderHintIsPinned (phpunit): a cm-com provider hint creates a client for that provider only and sends through it

- GIVEN the caller specifies `providerHint: 'cm-com'` and that provider is configured
- WHEN the send runs
- THEN the hinted provider MUST be used directly without failover (caller-pinned).

### Requirement: Opt-in and opt-out compliance (REQ-WSA-005)

The adapter MUST refuse to send WhatsApp or SMS to a contact whose `consent_record` for that channel is `opted-out` and MUST automatically record opt-out on the recognised keywords (`STOP`, `STOPALL`, `UITSCHRIJVEN`).

#### Scenario: Opt-in and opt-out compliance, case 1
@e2e exclude covered by SmsAdapterSendGoldenTest::testGolden (phpunit), case 'consent refused', and SmsAdapterTest::testSendRefusedWhenConsentMissing: a refused ConsentService::canSend answers consentMissing and is the only call made, so no provider client is created; MessagingControllerTest::testSendConsentMissingMaps422 answers 422 with status consent-missing.

- GIVEN a contact has `consent_record.state: opted-out` for SMS
- WHEN any caller attempts to send SMS to them
- THEN the adapter MUST answer `consentMissing` and no provider call MUST be made
- AND the send API MUST answer HTTP 422 with status `consent-missing`.

#### Scenario: Opt-in and opt-out compliance, case 2
@e2e exclude covered by WhatsAppAdapterTest::testAStopFromAKnownContactIsRecordedOnTheContact and WhatsAppAdapterTest::testTheOptOutAcknowledgementGoesToTheSender (phpunit): an inbound STOP records an opt-out with source keyword-stop and sends the acknowledgement to the sender

- GIVEN an inbound WhatsApp message body is exactly "STOP" (case-insensitive)
- WHEN the adapter processes it
- THEN a `consent_record` MUST be written with `state: opted-out, source: keyword-stop` and an automatic acknowledgement template MUST be sent confirming the opt-out (this last template send is permitted under utility category).

#### Scenario: Opt-in and opt-out compliance, case 3
@e2e exclude covered by WhatsAppAdapterTest::testAnOptInFromAKnownContactIsRecorded and ConsentServiceTest::testOptInAfterOptOutKeepsHistory (phpunit): an opt-in reply records an opt-in with source chat-reply, and the earlier opt-out record stays in the store

- GIVEN an opted-out contact replies "JA" to the system's opt-in template
- WHEN the adapter processes it
- THEN a new `consent_record` with `state: opted-in, source: chat-reply` MUST be written; the prior opt-out MUST be retained in history (no destructive overwrite, an audit trail).

### Requirement: Send-budget enforcement per month (REQ-WSA-006)

Each provider MUST be capped by a per-tenant `message_send_budget`. Sends that would breach a `hardStop: true` budget MUST be refused; sends past the `alertThresholdPct` MUST trigger a notification but proceed.

#### Scenario: Send-budget enforcement per month, case 1
@e2e exclude covered in part by tests/Unit/Service/BudgetServiceTest.php::testTheLastMessageOfAHardStopBudgetPassesAndTheNextIsRefused (phpunit): with 4.999 of 5.000 sent under a hard stop the 5.000th send is allowed and, once recorded, the next attempt is refused; the adapters answer a refused send as `budgetExceeded` (SmsAdapterTest). The admin notification is fired by the threshold alert, not by the refusal, and is not asserted here

- GIVEN a monthly budget of 5.000 messages with `hardStop: true` and 4.999 already sent
- WHEN a 6th attempt is made
- THEN the first one (the 5.000th) MUST succeed and the second MUST be refused with `budgetExceeded` plus an admin notification.

#### Scenario: Send-budget enforcement per month, case 2
@e2e exclude covered by BudgetServiceTest::testRecordSendFiresAlertOncePerPeriod (phpunit): crossing the 0.8 threshold sends one notification, and further sends in the same period send none

- GIVEN a budget with `alertThresholdPct: 0.8` and 800 of 1.000 sent
- WHEN the 800th message goes through
- THEN an alert MUST fire exactly once for the period; subsequent sends in the same period MUST NOT re-alert.

#### Scenario: Send-budget enforcement per month, case 3
@e2e exclude covered by BudgetServiceTest::testResetPeriodsRollsExpiredBudget (phpunit): a budget past its periodResetAt gets currentPeriodMessages and currentPeriodCostEur 0 and a new periodResetAt

- GIVEN the period boundary is crossed (new month begins)
- WHEN the next send is attempted
- THEN `currentPeriodMessages` and `currentPeriodCostEur` MUST reset to 0 and `periodResetAt` MUST advance.

### Requirement: Cost capture from provider webhooks (REQ-WSA-007)

Outbound message cost MUST be captured from the provider's delivery webhook (where exposed) or estimated from the provider's published price-list when not exposed, and written to `message.costEur` for budget and reporting purposes.

#### Scenario: Cost capture from provider webhooks, case 1
@e2e exclude covered by tests/Unit/Service/CostCaptureServiceTest.php::testConvertsTheVendorPriceToEur (phpunit): a webhook with `Price` and `PriceUnit` sets `costEur` from the price converted to EUR, rounded to six decimals, with `costEstimated` false; tests/Unit/Service/BudgetServiceTest.php::testRecordSendAdvancesCounters (phpunit) shows `currentPeriodCostEur` rises by the recorded cost

- GIVEN Twilio's delivery webhook includes a `Price` field
- WHEN the webhook arrives
- THEN the `message.costEur` MUST be set from that value converted to EUR using the daily ECB rate, and `currentPeriodCostEur` MUST be incremented.

@e2e exclude covered by DeliveryCostRecorderTest::testTwilioPriceIsConvertedSavedAndBudgeted (phpunit): a delivered Twilio callback with Price -0.5 USD saves costEur 0.45 on the message and raises currentPeriodCostEur by the same amount, leaving currentPeriodMessages as it was; SmsAdapterTest::testADeliveryWebhookRecordsItsCostInsteadOfIngesting shows the SMS webhook hands the body to the recorder

#### Scenario: Cost capture from provider webhooks, case 2
@e2e exclude covered by tests/Unit/Service/CostCaptureServiceTest.php::testEstimatesFromThePriceTable (phpunit): without a usable cost in the webhook the cost comes from the price table for the given category and country, with `costEstimated` true in the metadata; testEstimatesAUtilityMessageInTheNetherlandsByDefault covers the defaults

- GIVEN Meta Cloud API does not return per-message cost in the webhook
- WHEN the delivery webhook arrives
- THEN the cost MUST be estimated from the provider's static price table (per-conversation pricing tier by category and country), and the `costEur` MUST be flagged `estimated: true` in the message metadata.

@e2e exclude covered by DeliveryCostRecorderTest::testMetaDeliveryIsEstimatedFromThePriceTable (phpunit): a Meta delivered status for a marketing message saves the price-table estimate with costEstimated true and adds it to the budget; WhatsAppAdapterTest::testADeliveryWebhookRecordsItsCostInsteadOfIngesting shows the WhatsApp webhook hands the body to the recorder

#### Scenario: Cost capture from provider webhooks, case 3
@e2e exclude covered by tests/Unit/Service/CostCaptureServiceTest.php::testMarksThePriceAsPendingWithoutARate (phpunit): with no rate the source currency and amount are kept and `costCurrencyPending` is true, and tests/Unit/Service/CostReconciliationServiceTest.php::testReconcileConvertsAndSavesUnderTheRowId (phpunit) converts the pending row to EUR once the rate is there

- GIVEN the daily ECB rate fetch fails
- WHEN a non-EUR-priced provider sends a webhook
- THEN the cost MUST be persisted in source currency with a follow-up reconciliation job to apply EUR once the rate becomes available.

@e2e exclude covered by DeliveryCostRecorderTest::testAMissingRateKeepsTheCostPendingAndTheBudgetUntouched (phpunit): with no rate the message keeps costSourceAmount 0.5 and costCurrency USD with costCurrencyPending true, and the budget is unchanged; DeliveryCostRecorderTest::testAMessageIsCountedOnce shows a repeated callback adds nothing

### Requirement: Media attachment support (REQ-WSA-008)

Inbound and outbound messages MUST support image, document, audio, and video attachments within the provider's size limits, stored in Nextcloud Files alongside the conversation.

#### Scenario: Media attachment support, case 1

- GIVEN an inbound WhatsApp image arrives
- WHEN the webhook is processed
- THEN the media MUST be downloaded from Meta within 5 minutes (Meta-imposed expiry), stored under the conversation's NC Files folder, virus-scanned via the existing pipelinq antivirus hook, and linked from the `message` record.

#### Scenario: Media attachment support, case 2

- GIVEN an agent attaches a PDF to an outbound WhatsApp message
- WHEN the send runs
- THEN the file MUST be uploaded to the provider's media API and the returned media-id MUST be used in the send call; size MUST be checked against Meta's 100MB limit upfront with a clear UI error if over.

#### Scenario: Media attachment support, case 3

- GIVEN the antivirus scan flags an inbound media item
- WHEN processing continues
- THEN the file MUST be quarantined (not deleted), the message MUST still be persisted with a `mediaQuarantined: true` marker, and the agent UI MUST display the body but suppress the preview.

### Requirement: Template approval lifecycle sync (REQ-WSA-009)

The adapter MUST periodically sync template approval state from Meta (and equivalent for BSPs) and reflect status changes in `message_template.status`, alerting on rejections.

#### Scenario: Template approval lifecycle sync, case 1
@e2e exclude covered by TemplateApprovalSyncServiceTest::testAPendingTemplateApprovedByTheProviderBecomesApproved and MessagingServiceCoverageTest::testPreflightAsksForApprovedTemplatesOfTheRegister (phpunit): a pending template the provider reports approved is saved in place as approved with a new lastSyncedAt, and the send picker's preflight offers only approved templates

- GIVEN a template was submitted as `pending`
- WHEN the sync job runs and Meta reports it as `approved`
- THEN the local `status` MUST update to `approved`, `lastSyncedAt` MUST update, and the template MUST become available in send-pickers.

#### Scenario: Template approval lifecycle sync, case 2
@e2e exclude covered by TemplateApprovalSyncServiceTest::testAnApprovedTemplateDisabledByTheProviderIsDisabledAndNotified and MessagingServiceCoverageTest::testPreflightAsksForApprovedTemplatesOfTheRegister (phpunit): an approved template the provider disables is saved in place as disabled and the admin gets one messaging_template_status_changed notification, and the send picker's preflight offers only approved templates. Not asserted: the provider's reason in the Templates table on board PqAdminConnections, and that a send already in flight completes

- GIVEN a previously approved template is `disabled` by Meta (e.g. for category violation)
- WHEN the sync detects the change
- THEN the template MUST be marked `disabled`, an admin notification MUST fire, and the template MUST disappear from new-send pickers (in-flight sends complete).
- AND the alert is a Nextcloud notification; the Templates table on board `PqAdminConnections` shows the status with the provider's reason.

#### Scenario: Template approval lifecycle sync, case 3
@e2e exclude covered by TemplateApprovalSyncServiceTest::testTheSyncAfterAnOutageReconcilesEveryChangeAndAlertsOnRejectedAndDisabled (phpunit): a sync that fails because the provider is unreachable changes nothing, and the next successful sync stores every changed status and notifies the admin once per template that became rejected or disabled

- GIVEN the sync job cannot reach Meta for 24 hours
- WHEN the next sync attempt succeeds
- THEN any status changes that occurred during the outage MUST be reconciled and an admin alert MUST fire if any reconciled state is `rejected`/`disabled`.

### Requirement: Two-way conversation threading (REQ-WSA-010)

Outbound and inbound messages on the same contact and provider MUST thread into a single conversation timeline that the KCC agent sees as one continuous chat, regardless of which agent sent which message.

#### Scenario: Two-way conversation threading, case 1

- GIVEN agent A sends an outbound WhatsApp at 09:00 and agent B replies inbound is received at 10:00 and agent C sends another outbound at 11:00
- WHEN the KCC opens the contact's conversation
- THEN all three messages MUST appear in chronological order in the same conversation thread.

#### Scenario: Two-way conversation threading, case 2

- GIVEN the same contact is reached on both WhatsApp and SMS
- WHEN the KCC views the contact
- THEN the two channels MUST be visible as separate conversation tabs (not merged) but both MUST link to the same contact record.

#### Scenario: Two-way conversation threading, case 3

- GIVEN an outbound message fails delivery and the agent retries with a different body 10 minutes later
- WHEN the conversation is viewed
- THEN both the failed attempt and the retry MUST appear in the timeline with clear status indicators (no silent overwrite).

