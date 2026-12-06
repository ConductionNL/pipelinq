# Tasks: mail-connected-files-on-ticket-or-lead

- [x] 1 `lib/Listener/MailConnectedListener.php` on ObjectUpdatedEvent, registered in `ListenerRegistrar`; only ticket and lead, only added links, only with a signed-in user, a failure logged
  - Verify: PHPUnit `tests/Unit/Listener/MailConnectedListenerTest.php` (3)
- [x] 2 `lib/Service/Mail/ConnectedMailReader.php` and `ConnectedMailFiler.php`
  - Verify: PHPUnit `tests/Unit/Service/Mail/ConnectedMailFilerTest.php` (8): added links, link parsing, names, the .eml then the attachments, collisions, nothing for an unreadable mail, subject and attachment decoding
- [x] 3 The browser's own filing removed from `src/mailCreateDialog/` (Vitest 11)
- [x] 4 Live: `tests/e2e/mail-new-ticket-or-lead.spec.ts` 4/4 on own Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main e0d6bfc1, Nextcloud Mail 5.13.4 on GreenMail 2.1.15: a new ticket holds the .eml and the PDF, a new lead its .eml, an existing lead picked in the panel's search gets the .eml and is listed as connected
