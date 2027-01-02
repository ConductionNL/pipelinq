# pos-payment-provider-adapter Specification

## Purpose

A pluggable payment provider adapter for the point of sale: initiating, capturing and refunding payments, encrypted provider credentials, validated webhooks, provider configuration and the transaction lifecycle that follows the payment. Synced from the archived change `2026-06-14-pos-payment-provider-adapter`.

## Requirements

### Requirement: Payment Provider Adapter Interface (REQ-PAY-001)

The system MUST provide a pluggable adapter interface that all payment providers implement.

**Feature tier**: MVP

#### Scenario: MollieAdapter implements PaymentProviderInterface
@e2e exclude covered by MollieAdapterTest::testInitiateSendsCorrectMolliePayload (phpunit): initiate POSTs to Mollie /v2/payments and returns sessionId tr_..., the checkout redirectUrl and status pending

- GIVEN the `MollieAdapter` class exists
- WHEN a developer instantiates it and calls `initiate($transactionData, €50.00, "ideal")`
- THEN it MUST return `{ "sessionId": "tr_...", "redirectUrl": "https://mollie.com/pay/...", "status": "pending" }`
- AND the redirectUrl MUST be valid for the configured Mollie account

#### Scenario: CcvAdapter initiates PIN terminal payment
@e2e exclude covered by CcvAdapterTest::testInitiateSendsCorrectCcvPayload (phpunit): initiate sends terminalId kassa-01 and returns the CCV reference as sessionId, redirectUrl null and status pending

- GIVEN a CCV terminal with ID "kassa-01" is configured
- WHEN `CcvAdapter::initiate($transactionData, €45.99, "card")` is called
- THEN it MUST return `{ "sessionId": "CCV20260520...", "redirectUrl": null, "status": "pending" }`
- AND the sessionId MUST contain the CCV transaction reference for webhook matching

#### Scenario: AdyenAdapter routes to Adyen API
@e2e exclude covered by PaymentAdapterScenarioTest::testAdyenInitiateCallsThePaymentsEndpointWithTheMerchantAccount (phpunit): initiate POSTs to the sandbox Checkout /payments endpoint with the configured merchantAccount and returns Adyen's pspReference as sessionId

- GIVEN Adyen credentials are configured in sandbox mode
- WHEN `AdyenAdapter::initiate($transactionData, €99.99, "card")` is called
- THEN it MUST call the Adyen `/payments` endpoint with correct merchant account
- AND return a sessionId reference that Adyen returns in the response

#### Scenario: StripeAdapter creates PaymentIntent
@e2e exclude covered by StripeAdapterTest::testInitiateCreatesPaymentIntentInCents (phpunit): initiate for 25.50 card posts amount 2550 and currency eur to Stripe and answers sessionId pi_1ABC (the PaymentIntent id) with status pending.

- GIVEN Stripe API key is configured
- WHEN `StripeAdapter::initiate($transactionData, €25.50, "card")` is called
- THEN it MUST create a Stripe PaymentIntent with amount in cents (2550) and currency `eur`
- AND return the PaymentIntent id (`pi_...`) as the sessionId, with status `pending`

#### Scenario: Refund calls provider-specific refund endpoint
@e2e exclude covered by PaymentAdapterScenarioTest::testStripeRefundCallsTheRefundsEndpointAndAnswersTheRefund (phpunit): refund POSTs to Stripe /v1/refunds for pi_123 and returns sessionId pi_123, refundId re_456 and status refunded

- GIVEN a settled transaction with `paymentSessionId="pi_123"` and `paymentProvider="stripe"`
- WHEN `StripeAdapter::refund("pi_123", "Artikel defect")` is called
- THEN it MUST call Stripe `/refunds` endpoint
- AND return `{ "sessionId": "pi_123", "refundId": "re_456", "status": "refunded" }`

### Requirement: Provider Credential Storage & Encryption (REQ-PAY-002)

Pipelinq holds no PSP API key (see "Pipelinq holds no PSP API key"). It stores a reference to a credential in OpenRegister's credential broker, and the one secret it still holds itself, the webhook signature secret, is stored encrypted and never exposed in API responses or logs.

**Feature tier**: MVP

#### Scenario: A submitted API key is not stored, the credential reference is
@e2e exclude admin API rule with no screen of its own: covered by PosPaymentServiceTest::testUpdateProviderRefusesTheRetiredApiKeyAndStoresTheCredentialReference (phpunit): of an update carrying `apiKey`, `credentialId` and `webhookSecret`, the response and the stored config hold the credential id and no API key anywhere, and the webhook secret is stored encrypted and returned masked.

- GIVEN an admin submits `apiKey` `sk_live_secret` together with `credentialId` `cred-uuid-1234` for Mollie
- WHEN `PosPaymentService::updateProvider()` stores the update
- THEN the credential id is stored and returned, and no API key is stored, encrypted or not
- AND the response does not include any API key

#### Scenario: A provider without a credential cannot take a payment
@e2e exclude backend rule with no screen of its own: covered by PosPaymentScenarioTest::testAProviderWithoutACredentialCannotTakeAPayment (phpunit): initiating a payment for a provider with no credential id is refused with "Payment provider mollie has no credential", the broker is never resolved, and the transaction is not saved.

- GIVEN a confirmed transaction and a provider that has no credential id
- WHEN a payment is initiated with that provider
- THEN the request is refused with an error that the provider has no credential
- AND no call is made through the broker and the transaction is unchanged

#### Scenario: A webhook with a wrong signature changes nothing
@e2e exclude webhook rule with no screen of its own: covered by PosPaymentScenarioTest::testAWronglySignedWebhookChangesNothing and PosPaymentWebhookTest::testABadSignatureIsRefusedBeforeParsing (phpunit): a payload signed with another secret returns an invalid result with "Signature mismatch", nothing is saved, the transaction stays pending and the payload is not parsed.

- GIVEN a provider with a webhook secret and a pending transaction
- WHEN a webhook arrives whose signature does not match the secret
- THEN `handleWebhook()` reports it as invalid without parsing the payload, and the controller answers 400 "Invalid webhook signature"
- AND the transaction state is not updated

### Requirement: Payment Initiation (REQ-PAY-003)

The system SHALL let a cashier start a payment for a transaction with one of the configured payment providers.

Cashiers can initiate a payment from a POS transaction for one of the configured payment providers.

**Feature tier**: MVP

#### Scenario: Initiate Mollie payment from transaction

- GIVEN a cashier is on a `confirmed` posTransaction detail view with total €21.53
- WHEN they click "Betalen met Mollie"
- THEN the system MUST call `POST /api/pos-payments/{id}/initiate` with `{ "providerName": "mollie", "paymentMethod": "ideal" }`
- AND the transaction MUST be updated with:
  - `paymentProvider = "mollie"`
  - `paymentSessionId = "tr_WDqYK6vllg"` (from Mollie response)
  - `paymentStatus = "pending"`
  - `paymentMethod = "ideal"`
- AND if `redirectUrl` is returned, the browser MUST navigate to it (Mollie redirect flow)

#### Scenario: PIN terminal payment captures immediately

- GIVEN a CCV PIN terminal is connected and configured
- WHEN a cashier initiates a payment of €89.97
- THEN the system MUST call `CcvAdapter::initiate()` with terminal ID
- AND the terminal device MUST show the payment prompt (€89,97 on screen)
- AND when the customer completes the PIN entry, the webhook MUST update the transaction to `paymentStatus = "captured"`
- AND no manual "Capture" button click is required by the cashier

#### Scenario: Invalid provider returns 422
@e2e exclude covered by PosPaymentScenarioTest::testAnUnknownProviderIsRefusedWith422AndTheTransactionStaysConfirmed (phpunit): initiate with providerName fake_provider answers 422 'Provider fake_provider is not configured', saves nothing and leaves the transaction confirmed.

- GIVEN a cashier attempts to pay via a provider that is not configured or disabled
- WHEN they call `POST /api/pos-payments/{id}/initiate` with `providerName="fake_provider"`
- THEN the system MUST return HTTP 422 with error message "Provider fake_provider is not configured"
- AND the transaction MUST remain in `confirmed` status

#### Scenario: Initiate payment with incorrect amount

- GIVEN a transaction total is €50.00
- WHEN the payment is initiated with the wrong amount (e.g., €5.00)
- THEN the system MUST still initiate the payment with €5.00 (do not second-guess the cashier)
- AND if the provider returns a validation error, the error MUST be shown to the cashier
- AND the transaction MUST remain in `confirmed` status

### Requirement: Payment Capture (REQ-PAY-004)

Payments that authorize but do not immediately settle MUST be captured to finalize the charge.

**Feature tier**: MVP

#### Scenario: Capture Stripe payment via API
@e2e exclude covered by StripeAdapterTest::testCaptureCallsThePaymentIntentCaptureEndpoint (phpunit): capture of pi_2 POSTs to /v1/payment_intents/pi_2/capture and maps Stripe's succeeded to settled, a Stripe error answers failed; PosPaymentServiceCoverageTest::testSettledCapturePersistsAndEmits and testFailedCaptureChangesNothing show the service saves the mapped paymentStatus on success and saves nothing on failure; PosPaymentControllerTest::testCaptureReturnsSettledPayment covers the capture endpoint.

- GIVEN a transaction with `paymentStatus = "pending"` and `paymentProvider = "stripe"`
- WHEN the capture is requested through `POST /api/pos-payments/{id}/capture`
- THEN `StripeAdapter::capture(sessionId)` MUST call Stripe `/v1/payment_intents/{id}/capture`
- AND on success, the transaction MUST be saved with the mapped `paymentStatus` (`succeeded` is `settled`, `requires_capture` is `captured`)
- AND on failure, the capture MUST answer `failed` with Stripe's error and the transaction MUST NOT be changed

#### Scenario: Mollie payment webhook auto-settles
@e2e exclude covered by PosPaymentScenarioTest::testASignedMolliePaidWebhookSettlesTheTransactionDirectly (phpunit): a correctly signed Mollie paid webhook through handleWebhook saves the pending transaction straight to paymentStatus settled

- GIVEN a Mollie iDEAL payment is initiated and customer completes payment
- WHEN Mollie webhook arrives at `POST /webhook/mollie` with signature validation
- THEN `PosPaymentService::handleWebhook()` MUST update the transaction directly to `paymentStatus = "settled"`
- AND no explicit "Capture" step is required

#### Scenario: CCV PIN terminal does not require explicit capture

- GIVEN a CCV PIN payment is initiated and customer completes PIN entry
- WHEN the CCV webhook arrives, the transaction status MUST move to `captured` and then `settled`
- AND no manual "Capture" button is shown for CCV transactions on the detail view

### Requirement: Payment Refund (REQ-PAY-005)

The system SHALL refund a settled payment only with manager permission.

Settled payments can be refunded. Refund requires manager permission.

**Feature tier**: MVP

#### Scenario: Refund Stripe payment
@e2e exclude covered by PosPaymentInitiateRefundTest::testAManagerRefundsASettledPayment (phpunit): a manager's refund with reason 'Wrong item' calls the provider's refund with the session id and reason and saves paymentStatus refunded, refundReason and an ISO refundedAt; PosPaymentControllerTest::testRefundMaps403ForNonManager answers 403 for a non-manager; StripeAdapterTest::testRefundCallsRefundsEndpoint shows the Stripe refund goes to /v1/refunds and answers refunded with the refund id.

- GIVEN a settled transaction with `paymentProvider = "stripe"` and `paymentSessionId = "pi_123"`
- WHEN a manager clicks "Terugboeken" and enters reason "Artikel beschadigd"
- THEN the system MUST call `POST /api/pos-payments/{id}/refund` with `{ "reason": "Artikel beschadigd" }`
- AND `AuthorizationService` MUST verify the user has manager permission; return 403 if not
- AND `StripeAdapter::refund()` MUST call Stripe API and return refund confirmation
- AND the transaction MUST be updated with:
  - `paymentStatus = "refunded"`
  - `refundReason = "Artikel beschadigd"`
  - `refundedAt = {{iso-timestamp}}`

#### Scenario: Refund not allowed for draft transaction
@e2e exclude covered by PosPaymentInitiateRefundTest::testTheRefusalsInOrder (phpunit): a manager's refund of a transaction whose paymentStatus is pending is refused with 'Transaction payment not settled', no provider is called and nothing is saved; PosPaymentControllerTest::testRefundWithoutAReasonMaps422 (phpunit) shows the controller answers such a service refusal with 422 and its sentence

- GIVEN a transaction with `status = "draft"` or `paymentStatus != "settled"`
- WHEN a manager attempts to refund
- THEN the system MUST return HTTP 422 with error "Transaction payment not settled"
- AND status MUST remain unchanged

#### Scenario: Mollie refund via webhook
@e2e exclude covered by PosPaymentScenarioTest::testASignedMollieRefundedWebhookMarksTheTransactionRefunded (phpunit): a signed Mollie refunded webhook saves the transaction as paymentStatus refunded with refundedAt

- GIVEN a transaction has been refunded via Mollie dashboard
- WHEN Mollie sends a settlement webhook indicating a refund
- THEN the webhook MUST update the transaction to `paymentStatus = "refunded"` automatically

### Requirement: Webhook Reception & Validation (REQ-PAY-006)

Payment providers POST settlement webhooks to the app. Webhooks MUST be validated using provider-specific signatures.

**Feature tier**: MVP

#### Scenario: Mollie webhook validation
@e2e exclude covered by MollieAdapterTest::testValidateWebhookAcceptsCorrectSignature and testValidateWebhookRejectsBadSignature (phpunit): HMAC-SHA256 of the payload with the secret verifies, a wrong, empty or missing signature does not; PosPaymentScenarioTest::testAWronglySignedWebhookChangesNothing answers { status: invalid, error: Signature mismatch } and saves nothing; PosPaymentControllerTest::testWebhookRejectsWronglySignedPayload answers HTTP 400 'Invalid webhook signature'.

- GIVEN Mollie sends a webhook to `POST /webhook/mollie` with payload and `X-Mollie-Signature` header
- WHEN `PosPaymentService::handleWebhook("mollie", payload, signature)` is called
- THEN it MUST:
  1. Load the Mollie provider config from `IAppConfig`
  2. Decrypt the webhook secret
  3. Compute HMAC-SHA256(payload, secret) and compare to the header signature
  4. Return `{ "status": "ok" }` if valid OR `{ "status": "invalid", "error": "Signature mismatch" }` if not
- AND if invalid, HTTP 400 "Invalid webhook signature" MUST be returned and the transaction MUST NOT be updated

#### Scenario: CCV webhook signature validation
@e2e exclude covered by CcvAdapterTest::testValidateWebhookUsesHmacSha512WithMerchantConcat and PosPaymentScenarioTest::testAWronglySignedWebhookChangesNothing (phpunit): CCV accepts only HMAC-SHA512 over merchantId+payload, and a delivery that fails validation saves nothing

- GIVEN CCV sends a webhook with `X-CCV-Signature` header
- WHEN the webhook handler validates the signature
- THEN it MUST use CCV's signature algorithm (HmacSHA512 with merchantId concatenation) per CCV API docs
- AND only update the transaction if the signature validates

#### Scenario: Webhook payload parsing by provider
@e2e exclude covered by PosPaymentScenarioTest::testASignedMolliePaidWebhookSettlesTheTransactionDirectly and PosPaymentServiceTest::testSessionLookupQueriesWithContextInsideFiltersOnly (phpunit): the Mollie id is looked up as paymentSessionId and the matched transaction's paymentStatus is set from the mapped webhook status

- GIVEN a Mollie webhook payload with order ID `tr_WDqYK6vllg`
- WHEN the webhook is validated and routed to settlement handling
- THEN `PosPaymentService::handleSettlement()` MUST:
  1. Extract the sessionId (Mollie order ID) from the webhook payload
  2. Query the database for a posTransaction with matching `paymentSessionId`
  3. Extract payment status from the webhook (e.g., "paid", "expired", "cancelled")
  4. Update the transaction's `paymentStatus` accordingly

#### Scenario: Webhook for unknown transaction ignored
@e2e exclude covered by PosPaymentServiceCoverageTest::testUnmatchableSettlementLookups (phpunit): a session id no transaction carries reports unmatched and saves nothing (a failing lookup is logged); PosPaymentControllerTest::testWebhookForAnUnmatchedSessionIsNotAcknowledged answers 503 with status unmatched, and testWebhookWithNoSessionIdStaysAcknowledged answers 200 ignored for a payload without a session id.

- GIVEN a webhook arrives with a sessionId that does NOT match any transaction
- WHEN the webhook handler searches for the transaction
- THEN no transaction MUST be created or modified
- AND it MUST answer HTTP 503 with status `unmatched`, so the provider redelivers it (every supported provider stops on a 2xx and would lose a settlement that arrives before its transaction is stored)
- AND a payload without any session id MUST answer HTTP 200 with status `ignored`, since a redelivery can never match

#### Scenario: Duplicate webhook idempotency
@e2e exclude covered by PosPaymentServiceTest::testHandleSettlementIsIdempotentOnSameEventId and PosPaymentControllerTest::testWebhookReplayIsReportedAsDuplicateNotAsFreshSettlement (phpunit): a repeated event id saves nothing and answers duplicate, and both deliveries get HTTP 200

- GIVEN a settlement webhook has already been processed
- WHEN the same webhook is received again (same provider event ID)
- THEN the second webhook MUST be idempotent: the transaction status MUST remain `settled` (no duplicate refunds, no duplicate captures)
- AND HTTP 200 MUST be returned both times

### Requirement: Provider Configuration UI (REQ-PAY-007)

The system SHALL let an administrator configure payment provider credentials, test the connection and manage webhooks.

Administrators can configure payment provider credentials, test connections, and manage webhooks.

**Feature tier**: MVP

#### Scenario: Configure Mollie credentials

- GIVEN an admin is on `/settings/payment`
- WHEN they click the "Mollie" card and enter `sk_live_ABC123DEF456`
- THEN clicking "Opslaan" MUST:
  1. Encrypt the API key
  2. Store it in `IAppConfig`
  3. Call `POST /api/payment-providers/mollie/test` to verify connectivity
  4. Show "Verbinding succesvol getest op {{timestamp}}"

#### Scenario: Test CCV connection fails gracefully
@e2e exclude covered by CcvAdapterTest::testTestConnectionRecognisesInvalidCredentials (phpunit): a 401 from CCV answers status error with the 'Invalid API credentials' message; PosPaymentServiceCoverageTest::testConnectionRecordsTheResult shows the service returns the adapter's verdict and only records lastTestedAt and testResult.

- GIVEN CCV credentials are invalid
- WHEN the admin runs the connection test
- THEN the system MUST call `CcvAdapter::testConnection()`
- AND when CCV API returns 401 or 403, the test MUST answer error "Fout: Invalid API credentials. Controleer uw API key."
- AND the test MUST only record `lastTestedAt` and `testResult`; saving the provider is a separate request the result does not block

#### Scenario: Disable provider for transactions

- GIVEN a provider is configured but the admin wants to disable it temporarily
- WHEN they toggle "Deze provider inschakelen" to OFF
- THEN transactions MUST NOT be routable to that provider (UI dropdown does not show it)
- AND existing transactions with that provider MUST still show their payment status correctly

#### Scenario: Per-provider configuration fields

- GIVEN the Mollie card on `/settings/payment`
- WHEN the admin expands it, they MUST see:
  - Checkbox: "Deze provider inschakelen"
  - Radio buttons: "Sandbox" / "Productie"
  - Text input: "API Key" (masked)
  - Text input: "Webhook Secret" (masked)
  - Button: "Verbinding testen"
  - Timestamp: "Laatst getest op {{time}}" (if tested)
- AND CCV card MUST additionally show:
  - Text input: "Terminal ID" (e.g., "kassa-01")

### Requirement: Payment Method Selection (REQ-PAY-008)

The system SHALL let the cashier choose the payment method and provider when confirming a transaction.

Cashiers select the payment method and provider when confirming a transaction.

**Feature tier**: MVP

#### Scenario: Payment method dropdown on transaction confirmation

- GIVEN a PosTransactionForm is being edited with line items and totals calculated
- WHEN the cashier is about to confirm the transaction
- THEN above the "Bevestigen" button, a dropdown MUST appear: "Betaalmethode"
- AND the dropdown options MUST be:
  - Contant (cash) — always available
  - Cadeaubon (voucher) — if configured
  - Rekening (account sale) — if client is selected
  - Mollie — if enabled in settings
  - CCV — if enabled in settings
  - Adyen — if enabled in settings
  - Stripe — if enabled in settings

#### Scenario: Select Mollie iDEAL as payment method

- GIVEN "Mollie" is selected in the payment method dropdown
- WHEN a sub-dropdown or radio buttons appear showing "iDEAL" and "Bancontact"
- THEN the cashier selects "iDEAL"
- AND clicking "Bevestigen" MUST call `confirmTransaction()` and then `initiatePayment(mollie, ideal)`

#### Scenario: PIN terminal payment method shows no sub-options

- GIVEN "CCV" is selected in the payment method dropdown
- WHEN no sub-menu appears (CCV does not offer choice of method like Mollie)
- AND clicking "Bevestigen" MUST call `confirmTransaction()` and then `initiatePayment(ccv, card)`
- AND the terminal prompt MUST appear on the PIN device

#### Scenario: Cash payment bypasses payment service

- GIVEN "Contant" is selected
- WHEN "Bevestigen" is clicked
- THEN the transaction MUST be confirmed with:
  - `paymentProvider = "cash"`
  - `paymentStatus = "settled"` (no capture step needed)
  - `paymentMethod = "cash"`
- AND no `initiatePayment()` call MUST be made

### Requirement: Transaction Status Lifecycle with Payments (REQ-PAY-009)

The system SHALL move a transaction through its lifecycle states as its payment status changes.

Transactions flow through lifecycle states including payment status updates.

**Feature tier**: MVP

#### Scenario: Transaction status transitions with card payment

- GIVEN a POS transaction with items and total of €50.00
- WHEN the cashier confirms the transaction
- THEN `posTransaction.status = "confirmed"` and `paymentStatus = null` (awaiting payment method selection)
- WHEN the cashier selects "Stripe" and clicks confirm again
- THEN `paymentStatus = "pending"` (payment initiated)
- WHEN the webhook arrives with payment capture
- THEN `paymentStatus = "captured"` and if settlement is automatic, `paymentStatus = "settled"`
- AND the transaction detail view MUST show the timeline: Confirmed → Payment Pending → Payment Captured → Settled

#### Scenario: Parked transaction retains payment state

- GIVEN a confirmed transaction with `paymentStatus = "pending"` (payment in progress)
- WHEN the cashier clicks "Parkeren"
- THEN `posTransaction.status = "parked"` BUT `paymentStatus` MUST NOT change (still "pending")
- AND when the transaction is resumed, `paymentStatus` MUST still be "pending"
- AND the payment session MUST remain valid with the provider

### Requirement: Error Handling (REQ-PAY-010)

Payment failures and invalid transitions MUST show clear user-facing error messages in Dutch.

**Feature tier**: MVP

#### Scenario: Payment provider API timeout
@e2e exclude covered in part by ProviderTimeoutTest::testATimedOutStartAnswersConnectionLostAndNotPending (phpunit): a request that times out answers a failed start with the connection-lost message, never a pending one, and the same transaction starts again without anything to confirm (testTheSameTransactionCanBeStartedAgainAfterATimeout). Not covered: the message as the cashier sees it and the transaction row staying `confirmed`, which belong to the screen and the transaction store.

- GIVEN a cashier initiates a Stripe payment but Stripe API is unreachable
- WHEN the HTTP request times out after 5 seconds
- THEN the system MUST show "Verbinding met betalingsprovider verbroken. Probeer opnieuw." (Connection lost message)
- AND the transaction status MUST remain in `confirmed` (not advanced to `pending`)
- AND the cashier MUST be able to retry without reconfirming the transaction

#### Scenario: Insufficient funds webhook

- GIVEN a Stripe payment is initiated and the webhook returns "insufficient_funds"
- WHEN `handleWebhook()` processes this, it MUST extract the error from the provider webhook
- THEN the transaction MUST be updated to `paymentStatus = "failed"`
- AND the transaction detail view MUST show "Betaling geweigerd: Onvoldoende dekking"
- AND the transaction MUST remain `confirmed` (not refunded, allowing retry)

#### Scenario: Mollie order expired
@e2e exclude covered by PosPaymentScenarioTest::testASignedMollieExpiredWebhookFailsThePaymentOnly (phpunit): a signed Mollie expired webhook saves paymentStatus failed and leaves the transaction status confirmed

- GIVEN a Mollie iDEAL payment session was initiated but the customer did not complete payment within 15 minutes
- WHEN Mollie sends a webhook with status "expired"
- THEN the transaction MUST be updated to `paymentStatus = "failed"`
- AND the cashier MUST be able to re-initiate payment without changing the transaction

### Requirement: Shillinq Integration (REQ-PAY-011)

When a payment is settled, a CloudEvent MUST be emitted for Shillinq accounting.

**Feature tier**: MVP

#### Scenario: CloudEvent emitted on settlement
@e2e exclude covered by PosPaymentScenarioTest::testASignedMolliePaidWebhookSettlesTheTransactionDirectly (phpunit): settling dispatches pipelinq.PosPayment.settled with specversion, source, datacontenttype and the transactionId/reference/provider/method/session/total/settledAt data

- GIVEN a posTransaction reaches `paymentStatus = "settled"`
- WHEN the settlement event is processed
- THEN `PosPaymentService` MUST emit a CloudEvent via `WebhookService`:
  ```json
  {
    "specversion": "1.0",
    "type": "pipelinq.PosPayment.settled",
    "source": "/apps/pipelinq/pos/payment",
    "id": "{{uuid}}",
    "time": "{{settledAt}}",
    "datacontenttype": "application/json",
    "data": {
      "transactionId": "{{uuid}}",
      "reference": "TXN-2026-0001",
      "paymentProvider": "mollie",
      "paymentMethod": "ideal",
      "paymentSessionId": "tr_WDqYK6vllg",
      "total": 21.53,
      "settledAt": "2026-05-20T09:14:30+02:00"
    }
  }
  ```
- AND Shillinq MUST subscribe to `pipelinq.PosPayment.settled` to draft journal entries

#### Scenario: Refund event emitted to Shillinq
@e2e exclude covered by PosPaymentScenarioTest::testASignedMollieRefundedWebhookMarksTheTransactionRefunded and PosPaymentServiceTest::testARefundSettlementStampsRefundedAtAndEmitsTheRefund (phpunit): a refund dispatches pipelinq.PosPayment.refunded carrying the refund reason and the transaction total

- GIVEN a transaction is refunded
- THEN a CloudEvent with type `pipelinq.PosPayment.refunded` MUST be emitted with the refund reason and amount

### Requirement: Pipelinq holds no PSP API key

Pipelinq SHALL NOT accept, store, or transmit a PSP API key. Every outbound call to
Mollie, Stripe, Adyen or CCV SHALL go through OpenRegister's `CredentialBrokerService`,
carrying `{method, path, body}` plus a credential UUID and the credential owner's UID.

The transport SHALL reduce the adapter's URL to a **path**: the host is the broker's
host-lock, and an adapter that can name the host can name a different one. It SHALL
**strip** every broker-owned header (`Authorization`, `X-API-Key`, `apikey`) the adapter
built.

When the broker is unavailable, or a provider has no `credentialId`, the provider SHALL
fail closed with an explanatory error. There SHALL be no direct, app-authenticated
fallback path.

`PosPaymentService::updateProvider()` SHALL ignore a submitted `apiKey`/`apiSecret` rather
than persist it, and a repair step SHALL delete any stored before this release.

@e2e exclude Taking a real payment requires a live PSP account and moves money, so the
happy path cannot run in CI or against the dev instance. The security-relevant halves ARE
mechanically verified: `BrokerHttpTransportTest` pins the host-discard, the header-strip,
the fail-closed guards and the cURL tripwire; `PosPaymentServiceTest` pins that a submitted
key is not stored anywhere. The credential-picker UI is covered by the settings Playwright
run.

#### Scenario: A provider without a credential cannot take a payment
@e2e exclude covered by PosPaymentScenarioTest::testAProviderWithoutACredentialCannotTakeAPayment and BrokerHttpTransportTest::testItFailsClosedWithoutACredential (phpunit): initiatePayment refuses with 'Payment provider mollie has no credential' without resolving the broker, and the transport answers no response

- **WHEN** an operator initiates a payment on a provider with no `credentialId`
- **THEN** the provider fails closed with a message naming the missing credential
- **AND** no outbound call to the PSP is made

#### Scenario: The adapter's auth header never reaches the PSP
@e2e exclude covered by BrokerHttpTransportTest::testTheBrokerIsResolvedFromTheInjectedContainer and testAuthHeadersAreStripped (phpunit): the broker is called with only Content-Type; Authorization, X-API-Key and apikey are dropped

- **WHEN** an adapter builds an `Authorization` header and calls through the broker transport
- **THEN** that header is stripped before the broker call
- **AND** the broker injects the real secret server-side

#### Scenario: A request routed around the broker is refused, not sent
@e2e exclude covered by BrokerHttpTransportTest::testCurlTransportRefusesToSendTheBrokerManagedPlaceholder (phpunit): the cURL transport answers status 0 for a request carrying the placeholder and logs one error

- **WHEN** a request still carrying the broker-managed placeholder reaches the direct cURL transport
- **THEN** the request is NOT sent
- **AND** the failure is logged at error level

#### Scenario: A submitted API key is not persisted
@e2e exclude covered by PosPaymentServiceTest::testUpdateProviderRefusesTheRetiredApiKeyAndStoresTheCredentialReference and PosPaymentScenarioTest::testASubmittedApiKeyIsLoggedAsIgnored (phpunit): the apiKey appears nowhere in app config and a warning names the ignored field

- **WHEN** a client POSTs an `apiKey` to the provider-update endpoint
- **THEN** the key is not written to app config, encrypted or otherwise
- **AND** the submission is logged as ignored

### Requirement: The webhook secret remains app-held

`webhookSecret` SHALL remain stored by Pipelinq, encrypted at rest. It verifies an HMAC on
an INBOUND webhook — a local verify operation, not an outbound request header — so a
constrained outbound HTTP proxy cannot carry it. It SHALL move to the broker only when the
broker gains a sign/verify capability.

`PosPaymentServiceTest`.

#### Scenario: The webhook secret survives the migration
@e2e exclude covered by RemoveLegacyPspKeysWebhookSecretTest::testTheWebhookSecretIsLeftUntouched and PosPaymentScenarioTest::testASignedMolliePaidWebhookSettlesTheTransactionDirectly (phpunit): the repair step deletes only apiKey/apiSecret rows, and a webhook signed with the stored secret still verifies and settles

- **WHEN** the PSP keys are removed from app config
- **THEN** the stored `webhookSecret` is left untouched
- **AND** inbound webhook HMAC verification continues to work
