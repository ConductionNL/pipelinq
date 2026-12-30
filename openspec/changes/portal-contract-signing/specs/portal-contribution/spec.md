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

#### Scenario: A non-administrator's assertion is refused by the receiver
@e2e exclude Receiver contract; pinned by PortalContractControllerTest

- **GIVEN** a valid portal assertion for a contact of the organisation whose `clientRole` claim is not `administrator`, or is absent
- **WHEN** it reaches the sign or refuse receiver
- **THEN** pipelinq answers 403 and records nothing

#### Scenario: A named signer is matched to the person, not to a typed name
@e2e exclude Receiver contract; pinned by PortalContractSignatureTest and PortalContractControllerTest

- **GIVEN** a contract naming signer A, bound to A's portal subject in the signer's `subjectRef`
- **WHEN** administrator B's assertion types A's name
- **THEN** the signature is refused with 403 and nothing is saved; a signer without a `subjectRef` is matched by name as before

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

#### Scenario: Two answers at once
@e2e exclude Concurrency at the server seam; pinned by PortalContractSignatureTest

- **GIVEN** a contract that awaits the client's signature
- **WHEN** a sign and a refuse arrive at the same moment
- **THEN** exactly one is recorded and the other is answered 409, because the status check and the save run under one lock on the contract

### Requirement: A contract's named signer is bound to a portal subject

An employee offers a contract for signing from its detail page. Each named signer who has a portal account of the contract's client carries that account's `subjectRef`, so only that person signs for the name.

#### Scenario: The signer list carries the subject
@e2e exclude Employee action at the server seam; pinned by ContractSigningOfferTest and ContractSigningControllerTest

- **GIVEN** a contract of client c1 with a named signer who has a portal account of client c1
- **WHEN** the employee offers the contract for signing
- **THEN** the contract's `signatureStatus` is `awaiting` and the signer carries that account's `subjectRef`

#### Scenario: A signer without an account is matched by name
@e2e exclude Receiver contract; pinned by PortalContractSignatureTest and ContractSigningOfferTest

- **GIVEN** a named signer with no portal account, or whose name two accounts of the client bear
- **WHEN** the contract is offered, and an administrator signs under that name
- **THEN** the signer carries no `subjectRef` and the signature is accepted as before

#### Scenario: A signed contract is not offered again
@e2e exclude Refusal at the server seam; pinned by ContractSigningControllerTest

- **GIVEN** a contract that is signed
- **WHEN** the employee offers it for signing
- **THEN** the answer is 409 and nothing is saved
