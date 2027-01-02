# A contract carries its terms and signers

## Why
The portal's contract page (board PtContractSign, ConductionNL/portaliq#5253) shows response time, availability, payment term, page count, who signs and who prepared the contract. `salesContract` carried none of these, so the page would have had to invent figures.

## What changes
- `salesContract` (1.8.0 to 1.9.0) gains `responseTimeHours`, `availability`, `paymentTermDays`, `pageCount`, `signers` (name, state, signedAt), `preparedBy`, `preparedByName` and `preparedAt`.
- The portal's `clientContracts` collection exposes them, except `preparedBy` (a user id stays server-side; the display name travels instead).
- The contract's Terms widget shows them in the admin form.

## Out of scope
The portal page itself (portaliq#5253) and sending signing requests (filinq).
