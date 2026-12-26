# Proposal: portal-contract-signing

Story: ConductionNL/portaliq#5254 (board conduction/PtContractSign). The portal side, the generic `clientRole` rule and the "Ondertekenen" block, is in portaliq's change `contract-sign-action`.

## Why

A client reads its contract in the portal but must still print, sign and mail it. Pipelinq owns the contract, so pipelinq records the signature or the refusal.

## What changes

- The salesContract schema (1.9.0 to 1.10.0) gets `signatureStatus` (awaiting, signed, refused), `signedName`, `signedAt`, `signedStatement`, `refusedAt` and `refusalReason`. An employee sets `signatureStatus` to `awaiting` to offer a contract for signing.
- The client contribution declares two endpoint row actions on `clientContracts`: `signContract` (the confirmation "Ik heb dit document gelezen en ik onderteken het" and the name) and `refuseContract` (a reason). Both are offered only while `signatureStatus` is `awaiting` and ask portaliq's `clientRole: administrator`.
- `POST /api/portal/contracts/sign` and `/refuse` verify portaliq's assertion, check again that the contract's `clientRef` is the client in the assertion, and record the signature (the signer marked signed on the signer list, or added) or the refusal with its reason. Refusals: 404 for another client's contract (counted by the brute-force throttler), 409 when the contract does not wait, 422 without the confirmation, the name or the reason.
- The client's contract projection carries `signatureStatus`, `signedName`, `signedAt` and `refusedAt`. The refusal reason stays server-side for Conduction.

## ADRs

ADR-005 (authorisation on the server, checked again by the owning app), ADR-022 (data in OpenRegister), ADR-037 (register fragments).
