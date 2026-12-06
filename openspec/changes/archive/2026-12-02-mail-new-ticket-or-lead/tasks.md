# Tasks: mail-new-ticket-or-lead

Live check (2 Dec 2026): own Nextcloud 34.0.6 on PostgreSQL 16, php -S, OpenRegister main e0d6bfc1
(+ openregister#11596 for files_antivirus 6.x uploads), pipelinq this branch, Nextcloud Mail 5.13.4 on a
GreenMail 2.1.15 inbox preloaded from `tests/e2e/fixtures/mail/`, files_antivirus 6.5.1 (executable mode,
clamscan with a local signature).

## 1. The ticket in the Mail panel

- [x] 1.1 Add fragment `lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzzzz-ticket-from-mail.json`: ticket `linkedTypes` gains `mail`, ticket `mailObjectTemplate` (request, channel email, status new, title, occurredAt, description)
  - Verify: PHPUnit `LinkedTypesConformanceTest` green with `mail` named on TicketDetail's `_linkedTypesNote`; live, the imported ticket schema carries `mail` and the template, and the panel shows "New ticket from this mail"
  - The template carries no `channelMetadata`: the panel fills only string values, and `mailRef` already lands in the description.

## 2. pipelinq's own dialog from the mail

- [x] 2.1 `lib/Listener/MailCreateDialogListener.php`: on Mail's page for a signed-in user add `pipelinq-mail-create-dialog.js` and the translations; registered in `ListenerRegistrar`
  - Verify: PHPUnit `tests/Unit/Listener/MailCreateDialogListenerTest.php`: Mail's page for a signed-in user yes, another app or a guest no
- [x] 2.2 Entry `src/mail-create-dialog.js` (webpack entry `pipelinq-mail-create-dialog.js`) registers a ticket and a lead entry on `window.OCA.OpenRegister.mailCreateDialogs`; the dialog code loads on the press
- [x] 2.3 `src/mailCreateDialog/`: the open-form actions for ticket and lead, the sender's contact and client, the default sales pipeline, the host that opens the dialog through `CnActionButtons`
  - Verify: Vitest `tests/vitest/mailNewTicketOrLead.spec.js` (16 tests)

## 3. The mail and its attachments on the record

- [x] 3.1 `src/mailCreateDialog/fileMailOnRecord.js`: the `.eml` and the attachments through OpenRegister's `files-multipart`; a failure warns and keeps the record
  - Verify: Vitest: names, target, upload, failure keeps the record; live, a refused upload left the ticket created and connected and showed the warning

## 4. Live proof

- [x] 4.1 Playwright against Nextcloud Mail 5.13 on a GreenMail inbox: a ticket and a lead from a mail, the mail's `.eml` and attachment on the ticket, the panel lists them as connected
  - Verify: `tests/e2e/mail-new-ticket-or-lead.spec.ts` 3/3 green on the sandbox; screenshots in the PR
  - Connecting the mail needs openregister#11598 for any Mail account other than id 1: the panel takes account 1 for Mail 5's `/box/…/thread/…` URLs, so the link POST is refused with 403 for everyone else. The sandbox ran with the account on id 1.
