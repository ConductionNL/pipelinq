# Tasks: portal-contract-signing

- [x] 1.1 salesContract 1.10.0: signature status, signer name and moment, statement, refusal moment and reason.
- [x] 1.2 `signContract` and `refuseContract` row actions on `clientContracts`, `clientRole: administrator`, offered while awaiting.
- [x] 1.3 Receivers `POST /api/portal/contracts/sign` and `/refuse` with the owner checked again, unit tests for every refusal.
- [x] 1.4 The client's contract projection carries the signature fields; golden and provider tests updated.
- [ ] 2.1 An employee can set a contract to awaiting signature from the contract detail page.
- [x] 1.5 The status check and the save run under one exclusive lock on the contract, so a second answer at the same moment is answered 409.
