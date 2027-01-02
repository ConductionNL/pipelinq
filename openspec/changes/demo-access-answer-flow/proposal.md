# A demo access request gets an automatic answer

## Why
The Zuiddrecht demo password stood on the login page. The `demo-access` form (pipelinq#6753) turns a
request on zuiddrecht.nl into a lead, and nobody answers it yet. The requester should get the sign-in
address and the access details within minutes, without a colleague, and without the password being
public anywhere. Tracked in pipelinq#7112.

## What changes
- pipelinq ships an OpenRegister flow, `Answer a demo access request`, on the lead schema
  (`lib/Settings/register.d/95-lead-demo-access-answer.json`). Every five minutes it reads the
  `demo-access` leads without an answer, mails the requester a short Dutch answer with
  https://cloud.zuiddrecht.nl, the password and the demo accounts, stamps `autoReplySentAt` on the
  lead and adds a note to it.
- The lead gets one new optional property, `autoReplySentAt` (date-time): when an automatic answer
  went out. Its empty value is what the flow looks for.
- A new flow step, `pipelinq.secret-setting`, puts one secret pipelinq setting on the items so the
  mail can name it. It reads only settings named `flow_secret_<name>`. The password lives in the
  setting `flow_secret_demo_access_password` on the instance, never in a repository or in the flow.
- A new flow step, `pipelinq.mail-account-send`, sends one mail per item from a mailbox in the
  Nextcloud Mail app, through Nextcloud's mail provider API (`OCP\Mail\Provider\IManager`, NC 30+),
  the way Calendar sends an invitation from the organiser's own account. The mailbox is the address in
  `flow_mail_sender_address` (default support@conduction.nl), held by the Nextcloud user in
  `flow_mail_sender_user`. Only the items whose mail was sent continue to the stamp and the note.

## Decisions
- **A flow shipped in pipelinq, not n8n** (Ruben, 2 Jan 2027).
- **Sent from the support@conduction.nl mailbox in the Mail app, never through the system mailer or
  SMTP settings** (Ruben, 2 Jan 2027). OpenRegister's own mail step sends through the system mailer, so
  the flow uses `pipelinq.mail-account-send` instead. A missing provider, user or mailbox stops the step
  before anything is sent; there is no fallback.
- **Send and stamp per lead.** A lead whose mail fails does not reach the stamp, and is tried again on
  the next run. A lead whose mail went out is stamped, whatever happened to the others.
- **A schedule, not `object.created`.** A schedule tries an unsent lead again on its next run. It also
  keeps the run from acting as `pipelinq-system`, the disabled account that writes a website lead.
  The flow runs every five minutes.
- **It runs as `admin`.** OpenRegister lets a schedule name only the account that switches it on,
  unless that account holds a delegation grant, and a grant expires. The administrator who adopts and
  enables the flow is therefore the account it runs as, as with the competitor-watch flow. The
  identity sits in the shipped definition, so an upgrade of pipelinq does not wipe it.
- **Earlier requests.** A `demo-access` lead from before the flow was switched on has no
  `autoReplySentAt` either, so it gets the answer on the first run. Those people asked for access.

## Out of scope
- Deploying and enabling the flow on cloud.conduction.nl. That waits for the next pipelinq beta.
- The zuiddrecht.nl form and its server-side post (portaliq#6049, portaliq#6062); portaliq's remote
  destination `conduction` is set in a separate portaliq PR.
