# Proposal: call-screen-side-column

## Why

An agent on a call works from the contact moment. Board PqContactMoment (KvK demo, lane G6) draws, beside the
conversation, who is calling, their organisation, the running cases and the earlier contact moments; under the
conversation the knowledge base articles for its subjects and quick buttons that add a note or a task on the running
case, or start a new request. Today `TicketDetail` has none of these: no side column, a knowledge base that only
searches what you type, and nothing that writes into the case app.

## What changes

All configuration in `src/manifest.json` (`TicketDetail`), over nextcloud-vue widgets; no PHP, no app code:

- `sideColumn`: `call-person` (facts on the client with the ticket's `contactsUid`, phone masked with Show),
  `call-organisation` (facts on `@object.client`), `call-cases` (the client's open cases through
  `/api/clients/{id}/cases`), `call-history` (the client's earlier `interaction` tickets).
- `ticket-kb` (kb-search) suggests on the ticket's title, disposition subject and the client's open request
  (nextcloud-vue `kb-suggest-on-subjects`).
- `ticket-quick-add` (party-actions): Note on the case and Task for the case handler, through OpenRegister's notes and
  tasks endpoints on the case the ticket names (`caseReference`, in the register/schema the installed case app answers,
  `@config.caseRegister`/`caseSchema`); New request for the same client. Each is checked against the agent's rights
  before it writes (`requires`, nextcloud-vue `cross-app-quick-actions`).
- Both new widgets sit in the Overview tab under the ticket data.

Nothing names KVK or a case app. KVK's specifics are its data (example set `kvk`) and, where wanted, a buildiq delta.

## Depends on

nextcloud-vue#2584 (`requires`, token register) and #2585 (`suggestFrom` list, caption). Until a release carrying them
is in pipelinq's lock, the permission check is not made (the server still refuses an unauthorised write) and the
suggestions read the first subject only.
