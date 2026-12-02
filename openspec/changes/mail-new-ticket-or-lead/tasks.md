# Tasks: mail-new-ticket-or-lead

## 1. The ticket in the Mail panel

- [ ] 1.1 Add fragment `lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzzz-ticket-from-mail.json`: ticket `linkedTypes` gains `mail`, ticket `mailObjectTemplate` (request, channel email, title, description, channelMetadata mailRef)
  - Verify: PHPUnit on the merged register: ticket linkedTypes include mail and the template names only ticket properties

## 2. pipelinq's own dialog from the mail

- [ ] 2.1 `lib/Listener/MailCreateDialogListener.php`: on Mail's page for a signed-in user add `pipelinq-mail-create-dialog.js` and the translations; registered in `ListenerRegistrar`
  - Verify: PHPUnit `tests/Unit/Listener/MailCreateDialogListenerTest.php`: Mail's page for a signed-in user yes, another app or a guest no
- [ ] 2.2 Entry `src/mail-create-dialog.js` (webpack entry `pipelinq-mail-create-dialog.js`) registers a ticket and a lead entry on `window.OCA.OpenRegister.mailCreateDialogs`; the dialog code loads on the press
- [ ] 2.3 `src/mailCreateDialog/`: the open-form actions for ticket and lead, the sender's contact and client, the default sales pipeline, the host that opens the dialog through `CnActionButtons`
  - Verify: Vitest `tests/unit/mailCreateDialog*.spec.js`

## 3. The mail and its attachments on the record

- [ ] 3.1 `src/mailCreateDialog/fileMailOnRecord.js`: the `.eml` and the attachments through OpenRegister's `files-multipart`; a failure warns and keeps the record
  - Verify: Vitest: names, target, upload, failure keeps the record

## 4. Live proof

- [ ] 4.1 Playwright against Nextcloud Mail 5.13 on a GreenMail inbox: a ticket and a lead from a mail, the mail's `.eml` and attachment on the ticket, the panel lists them as connected
  - Verify: `tests/e2e/mail-new-ticket-or-lead.spec.ts` green on the sandbox; screenshots in the PR
