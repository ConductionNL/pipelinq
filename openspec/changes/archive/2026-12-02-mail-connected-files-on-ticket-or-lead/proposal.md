---
kind: code
depends_on: [mail-new-ticket-or-lead]
---

# Proposal: mail-connected-files-on-ticket-or-lead

## Why

CASE EMAIL FIRST flow (b), for pipelinq: a mail connected to an EXISTING ticket or
lead from OpenRegister's Mail panel kept only the link; its message and
attachments stayed in the mailbox. mail-new-ticket-or-lead filed the mail only for
a record its own dialog created, from the browser. dossiq files a connected mail
server-side when the panel's `_linked/mail` save adds it (dossiq#7754); pipelinq
does the same, so both flows file through one path and both apps behave alike.

## What changes

- `MailConnectedListener` (OpenRegister's ObjectUpdatedEvent): for a ticket or a
  lead, every mail link the save added (`<accountId>/<messageId>`) is filed as the
  person who connected it.
- `ConnectedMailReader` reads the message from Nextcloud Mail with ownership
  checks (the account is the person's, Mail finds only their messages, the folder
  belongs to the account); `ConnectedMailFiler` stores the `.eml` and the
  attachments through OpenRegister's FileService under free names.
- The browser no longer files after "New … from this mail": the panel connects
  the new record, and the listener files it (no double filing). The two warning
  strings go.
- REQ-MTL-003 now covers any connected mail; the existing-lead scenario is added.
- Fix: the ticket fragment carries its `slug` (RegisterFragmentSlugTest).
