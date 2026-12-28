## ADDED Requirements

### Requirement: A client administrator signs or refuses their own contract in the portal

The client contribution SHALL declare the endpoint row actions `signContract` and `refuseContract` on
`clientContracts`, offered only while the contract's `signatureStatus` is `awaiting`, scoped by the
`clientId` claim and asking portaliq's `clientRole: administrator`. Pipelinq's receivers SHALL take the
client only from portaliq's verified assertion and SHALL refuse a contract whose `clientRef` is not that
client (404), a contract that does not wait (409), and a submission without the confirmation and a name,
or without a reason (422). Signing SHALL record the name, today's moment and the confirmation in the words
the client read, and mark the signer signed on the contract's signer list. Refusing SHALL record the
reason and the moment.

#### Scenario: Signing
@e2e exclude Receiver contract; pinned by PortalContractSignatureTest and PortalContractControllerTest

- **GIVEN** a contract of client c1 whose `signatureStatus` is `awaiting` and whose signer Jan de Vries is waiting
- **WHEN** portaliq forwards `signContract` for client c1 with the confirmation ticked and the name Jan de Vries
- **THEN** the contract's `signatureStatus` is `signed`, it records the name and the moment, and Jan de Vries reads as signed

#### Scenario: Signing needs the confirmation and a name
@e2e exclude Receiver contract; pinned by PortalContractSignatureTest and PortalContractControllerTest

- **GIVEN** the same contract
- **WHEN** `signContract` arrives without the confirmation or with an empty name
- **THEN** the answer is 422 and nothing is saved

#### Scenario: Refusing
@e2e exclude Receiver contract; pinned by PortalContractSignatureTest and PortalContractControllerTest

- **GIVEN** the same contract
- **WHEN** `refuseContract` arrives with a reason
- **THEN** the contract's `signatureStatus` is `refused` and it records the reason and the moment for Conduction

#### Scenario: Another client's contract
@e2e exclude Refusal at the server seam; pinned by PortalContractControllerTest

- **GIVEN** a contract of client c2
- **WHEN** a request whose assertion names client c1 tries to sign it, whatever client the body names
- **THEN** the answer is 404, nothing is saved and the attempt is counted by the brute-force throttler

#### Scenario: The actions ask the administrator role
@e2e exclude Declaration contract; pinned by PortalContractSigningTest, the refusal itself by portaliq's PortalRowActionControllerTest

- **GIVEN** the client contribution
- **WHEN** portaliq reads `signContract` and `refuseContract`
- **THEN** both declare `clientRole: administrator`, `scopeClaim: clientId` and are offered only on an awaiting contract

### Requirement: An employee sends a contract for signature from the contract page

The `salesContract` schema SHALL declare the action `send-for-signature` on the contract page header,
as configuration. Running it SHALL set the contract's `signatureStatus` to `awaiting`, which is what
offers the client administrator `signContract` and `refuseContract` in the portal. The action SHALL be
offered only while the contract has no `signatureStatus`, so a contract that waits, is signed or was
refused cannot be sent again.

#### Scenario: Sending a contract for signature
@e2e exclude Declaration contract; pinned by ContractSendForSignatureTest, the action run by OpenRegister's object-actions tests

- **GIVEN** a contract with no `signatureStatus`
- **WHEN** an employee chooses "Send for signature" on the contract page
- **THEN** its `signatureStatus` is `awaiting`, and the client administrator is offered `signContract` on it in the portal

#### Scenario: Only a contract without a signature status is sent
@e2e exclude Declaration contract; pinned by ContractSendForSignatureTest

- **GIVEN** a contract whose `signatureStatus` is `awaiting`, `signed` or `refused`
- **WHEN** an employee opens the contract page
- **THEN** "Send for signature" is not offered, with the message that the contract was already sent, signed or refused
