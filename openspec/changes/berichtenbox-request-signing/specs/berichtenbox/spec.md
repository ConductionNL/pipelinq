## ADDED Requirements

### Requirement: Logius requests are signed with the tenant's key (REQ-SIGN-018)

Every request Pipelinq sends to the Logius Berichtenbox MUST carry an RSA-SHA256 signature made with the tenant's PKI-overheid private key, over the exact bytes the request posts. Without a key, nothing is signed and nothing is sent.

#### Scenario: A request carries a signature over the bytes it sends
- GIVEN a tenant with a PKI-overheid certificate and key configured
- WHEN `BerichtenboxService` dispatches a queued message through `LogiusConnector`
- THEN the `X-Signature` header holds a base64 RSA-SHA256 signature that verifies with the tenant's public key over the posted body
- @e2e exclude a request header to Logius, not a page or an app route; proven by tests/Unit/Service/LogiusConnectorTest.php (testSignatureVerifiesOverTheCanonicalBody) and tests/Unit/Service/LogiusSendGoldenTest.php (testSendMessage, testSendMessageSignsWithTheTenantKey) (phpunit)

#### Scenario: No key, no dispatch
- GIVEN a tenant without a PKI-overheid certificate or key
- WHEN a message is dispatched
- THEN nothing is sent, and the message goes to retry or failed with the reason
- @e2e exclude a background dispatch, not a page or an app route; proven by tests/Unit/Service/BerichtenboxServiceTest.php (testDispatchOneRefusesWhenPkiMaterialMissing) (phpunit)

#### Scenario: The keyless digest never reaches Logius
- GIVEN any tenant
- WHEN `LogiusConnector::signRequest` is called without a key
- THEN it refuses instead of returning a `base64(sha256(body))` placeholder
- @e2e exclude a service method, not a page or an app route; proven by tests/Unit/Service/LogiusConnectorTest.php (testSignRequestRefusesWithoutAKey) and tests/Unit/Service/LogiusSendGoldenTest.php (testSendMessageWithoutAKeyPostsNothing) (phpunit)
