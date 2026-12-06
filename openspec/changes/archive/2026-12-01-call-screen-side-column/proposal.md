# Proposal: call-screen-side-column

## Why

An agent on a call works from the contact moment. Board PqContactMoment (KvK demo, lane G6) draws, beside the
conversation, who is calling, their organisation, the running cases and the earlier contact moments; under the
conversation the knowledge base articles for its subjects and quick buttons that add a note or a task on the running
case, or start a new request. Today `TicketDetail` has none of these: no side column, a knowledge base that only
searches what you type, and nothing that writes into the case app.

## What changes

All configuration over nextcloud-vue widgets; no PHP, no app code. The contact moment's call screen is the simple
structure's `TicketDetail` (`src/menu-layout.simple.json`), whose side column already draws the client, the handling,
the linked case, suggested colleagues and the follow-up for an interaction ticket. Added there, for interaction tickets:

- `call-person` first: the client of type person with the ticket's `contactsUid` (the caller), phone masked with Show.
  The existing Client card stays the organisation card.
- `call-cases` (the client's open cases through `/api/clients/{id}/cases`) and `call-history` (the client's
  interaction tickets before this one) after the linked case.
- `ticket-kb` (kb-search) suggests on the ticket's title, disposition subject and the client's open request
  (nextcloud-vue `kb-suggest-on-subjects`).
- `ticket-quick-add` (party-actions): Note on the case and Task for the case handler, through OpenRegister's notes and
  tasks endpoints on the case the ticket names (`caseReference`, in the register/schema the installed case app answers,
  `@config.caseRegister`/`caseSchema`); New request for the same client. Each is checked against the agent's rights
  before it writes (`requires`, nextcloud-vue `cross-app-quick-actions`).
- Both widgets are declared in `src/manifest.json`; they sit in the Overview tab under the ticket data on the full page,
  and under the contact-moment panel on the simple page. The full page keeps no side column, as before.

Nothing names KVK or a case app. KVK's specifics are its data (example set `kvk`) and, where wanted, a buildiq delta.

## Depends on

nextcloud-vue#2584 (`requires`, token register) and #2585 (`suggestFrom` list, caption). Until a release carrying them
is in pipelinq's lock, the permission check is not made (the server still refuses an unauthorised write) and the
suggestions read the first subject only.
