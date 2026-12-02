---
kind: code
depends_on: []
---

# Proposal: mail-new-ticket-or-lead

## Why

Ruben (2 Dec 2026, CASE EMAIL FIRST, for the workspace-demo README): a mail in
Nextcloud Mail becomes work in pipelinq the same way it becomes a case in
dossiq. Today OpenRegister's Mail panel offers only the lead: it opens
OpenRegister's generic form from the lead schema's `mailObjectTemplate`, which
leaves the required pipeline empty, so the save is refused, and the lead keeps
only a link to the mail. A ticket cannot be made from a mail at all, because the
ticket schema does not list `mail` among its linked types.

## What changes

- The ticket schema lists `mail` among its linked types and carries a
  `mailObjectTemplate` (a request ticket, channel email, the subject as title,
  the start of the mail as description), so OpenRegister's Mail panel offers
  "New Ticket from this mail" and lets a mail be connected to an existing
  ticket.
- pipelinq offers its own create dialogs to the Mail panel, the way dossiq offers
  its New case dialog: a small script on Mail's page pushes an entry for the
  ticket and one for the lead onto `window.OCA.OpenRegister.mailCreateDialogs`.
  The press opens pipelinq's open-form dialog (the same library dialog pipelinq's
  own pages use) with the mail's values filled in.
- The dialog picks what the mail already tells: the contact whose address is the
  sender and that contact's client, and for a lead the default sales pipeline.
- When the dialog saves, pipelinq files the mail on the new ticket or lead: the
  message as an `.eml` named after its subject and every attachment under its
  own name, through OpenRegister's file upload for the object. A filing failure
  leaves the created record and tells the person. The panel then connects the
  mail as before.

## Not in this change

- Filing the mail's files when a mail is connected to an EXISTING ticket or lead
  through the panel's search: the panel's link action does not call pipelinq.
- Moving the shared Mail-entry code (the `mailCreateDialogs` registration and
  the `.eml` filing) into @conduction/nextcloud-vue: it lands in both apps first
  and moves once dossiq's copy is merged too.

## Impact

- `lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzzz-ticket-from-mail.json` (new)
- `lib/Listener/MailCreateDialogListener.php` (new), `lib/AppInfo/ListenerRegistrar.php`
- `src/mail-create-dialog.js` (new entry), `src/mailCreateDialog/*` (new), `webpack.config.js`
- New capability spec `mail-to-ticket-or-lead`.
