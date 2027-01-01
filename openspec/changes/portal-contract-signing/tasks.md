# Tasks: portal-contract-signing

- [x] 1.1 salesContract 1.10.0: signature status, signer name and moment, statement, refusal moment and reason.
- [x] 1.2 `signContract` and `refuseContract` row actions on `clientContracts`, `clientRole: administrator`, offered while awaiting.
- [x] 1.3 Receivers `POST /api/portal/contracts/sign` and `/refuse` with the owner checked again, unit tests for every refusal.
- [x] 1.4 The client's contract projection carries the signature fields; golden and provider tests updated.
- [x] 2.1 An employee can set a contract to awaiting signature from the contract detail page (the `offer-for-signing` header action, `POST /api/contracts/{id}/offer-signature`).
- [x] 1.5 The receivers read the `clientRole` claim of portaliq's assertion and answer 403 unless it is `administrator` (portaliq#5769).
- [x] 1.6 salesContract 1.12.0: a signer item declares an optional `subjectRef` (pipelinq#6388), with a test on the merged register.
- [x] 2.2 The step that makes a contract ready for signing fills each signer's `subjectRef` from the portal account of that name (after 2.1; pipelinq#6388).
- [x] 1.7 The status check and the save run under one exclusive lock on the contract, so a second answer at the same moment is answered 409.
