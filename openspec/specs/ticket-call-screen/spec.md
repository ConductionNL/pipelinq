# ticket-call-screen Specification

## Purpose
The contact-moment page an agent works from during a call: the caller's context beside the ticket, suggestions from the knowledge base on the conversation's subjects, and quick additions to the linked case, each checked against the agent's rights.

## Requirements

### Requirement: The ticket page shows the caller's context beside the ticket

On a contact moment, `TicketDetail` in the simple structure SHALL show, in its side column, the client whose
`contactsUid` matches the ticket with the phone masked, the ticket's client, that client's open cases in the case app
and its earlier contact moments. A card
SHALL not show while the ticket does not name what it reads.

#### Scenario: A call from a known entrepreneur

@e2e exclude covered by tests/vitest/ticketCallScreenSideColumn.spec.js 'shows the caller by address-book UID with the phone masked, the open cases and three earlier contact moments' and 'masks the phone to its last four digits and shows the company the ticket names' (vitest): the simple ticket page's side column finds the caller by `contactsUid`, masks the phone to its last four digits with Show (`reveal`), shows the ticket's client as the company card by name and kind, and lists the client's open cases and the three earlier contact moments. Drawing the cards is nextcloud-vue's.

- GIVEN contact moment KC-2026-2231 with client Klusbedrijf Tim Bos and Tim Bos's address-book UID
- WHEN the agent opens it
- THEN the side column shows Tim Bos with his phone masked to its last four digits and Show, the company, its open cases and the three earlier contact moments

#### Scenario: A ticket without a client
@e2e exclude covered by tests/vitest/ticketCallScreenSideColumn.spec.js 'shows no caller card for a ticket without a client and without a UID' (vitest): for a contact moment with neither client nor contactsUid, the visibleWhen of all three side cards (caller, open cases, earlier contact moments) is false

- GIVEN a ticket without a client and without a UID
- WHEN the agent opens it
- THEN no side card shows

### Requirement: The agent adds to the linked case without leaving the call

The ticket page SHALL offer a note and a task on the case the ticket names, and a new request for the same client,
each checked against the agent's rights before it writes.

#### Scenario: Note on the case
@e2e exclude covered by tests/vitest/ticketCallScreenManifest.spec.js 'posts a note to the notes endpoint of the linked case, only when the ticket names a case' (vitest): the ticket page's Note on the case action is an open-form whose required note is POSTed to OpenRegister's notes endpoint of the case the ticket names

@e2e exclude covered by tests/vitest/ticketCallScreenManifest.spec.js 'posts a note to the notes endpoint of the linked case, only when the ticket names a case' (vitest): the quick-add action Note on the case is an open-form whose required message is posted to OpenRegister's notes endpoint of the ticket's `caseReference`, shown only when the ticket names a case and gated on the right to update it. Submitting the form is nextcloud-vue's.

- GIVEN a contact moment linked to a case the agent may update
- WHEN the agent presses Note on the case and saves a note
- THEN the note is posted to OpenRegister's notes endpoint of that case

#### Scenario: No right on the case
@e2e exclude covered by tests/vitest/ticketCallScreenManifest.spec.js 'checks the right to update the case and says why a note is not allowed' (vitest): Note on the case requires the update right on the case's register and schema, and gives "You may not add notes to this case." as the reason when it is refused

- GIVEN a contact moment linked to a case the agent may not update
- WHEN the page draws
- THEN Note on the case is disabled with "You may not add notes to this case."

### Requirement: The knowledge base suggests on the conversation's subjects

The ticket page SHALL suggest knowledge base articles on the ticket's title, its disposition subject and the client's
open request, under the caption "Found on the subjects of this conversation".

#### Scenario: Subjects of the call
@e2e exclude covered by tests/vitest/ticketCallScreenManifest.spec.js 'suggests on the title, the disposition subject and the open request, under its caption' (vitest): the knowledge base card suggests on the ticket's title, its disposition subject and the title of the client's open request, before anything is typed

- GIVEN contact moment KC-2026-2231 and the open request "Deregistratie: brief ontvangen"
- WHEN the agent opens it
- THEN the knowledge base card lists articles found on those subjects before the agent types
