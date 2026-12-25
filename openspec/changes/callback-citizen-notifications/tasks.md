# Tasks

- [x] 1.1 Register fragment: three e-mail rules on `crmTask` to `clientId.email`, switched off. Verify: `CallbackCitizenNotificationsTest`.
- [x] 1.2 `CallbackService::addAttempt` writes `lastAttemptAt` and `lastAttemptResult`. Verify: `CallbackServiceTest::testAddAttemptKeepsTheLatestAttemptAsPlainFields`.
- [ ] 2.1 After openregister#16930 is released: a live check on a stack with integriq (switch the rules on, create, attempt and complete a callback request for a client with an e-mail address; one mail each, none for a follow-up task).
- [ ] 2.2 The reference number (task uuid prefix) in the scheduled message, once OpenRegister offers the uuid as a placeholder.
- [ ] 2.3 MijnOverheid channel and the survey link on completion (separate changes).
- [ ] 3.1 Archive: the requirement moves into `openspec/specs/callback-management/spec.md`.
