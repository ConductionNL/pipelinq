# contact-log-dialog Specification

## Purpose
Logging a contact moment from a ticket in its own dialog, including changing the customer it belongs to.

## Requirements

### Requirement: A contact moment is logged from the ticket in its own dialog

Log contact on a ticket MUST open a dialog with the ticket it belongs to, a channel, inbound or outbound, a date and a time filled with now, the duration, a subject, notes and the customer. Saving MUST create a ticket of type `interaction` with `parentTicket` set to the ticket and `client` set to the ticket's customer.

#### Scenario: Pieter logs a call-back
@e2e exclude covered by tests/vitest/contactLogDialog.spec.js 'saves a contact moment under the ticket, for its customer' (vitest): Save creates an interaction under the ticket for its customer with the channel, direction, time, subject and notes, and closes the dialog. The new moment appearing in the ticket's Contact moments tab is not driven.
- GIVEN ticket PQ-2026-0417 for Sanne de Vries
- WHEN Pieter logs an outbound phone contact "Teruggebeld over het podium"
- THEN a contact moment for Sanne is saved under PQ-2026-0417 and appears in its Contact moments tab

### Requirement: The customer of a contact moment can be changed in the dialog

The Customer field of the contact-log dialog MUST be a picker that starts on the ticket's customer and searches the customers by name. Saving MUST set the contact moment's `client` to the customer picked in the dialog, so a call from someone other than the ticket's customer is logged for the right person.

#### Scenario: A neighbour calls about Sanne's ticket
@e2e exclude covered by tests/vitest/contactLogDialog.spec.js "draws the customer as a picker that starts on the ticket's customer" and 'saves the contact moment for the customer picked in the dialog' (vitest): the Customer picker starts on the ticket's customer and Save writes the customer picked in it. The initials of the customer are asserted by 'initials the customer by first and last name, as the board ("SV")'.
- GIVEN ticket PQ-2026-0417 for Sanne de Vries
- WHEN Pieter opens Log contact, the Customer picker shows Sanne de Vries with her initials
- AND he picks Bakkerij De Graaf and saves
- THEN the contact moment is saved under PQ-2026-0417 for Bakkerij De Graaf

### Requirement: The ticket's contact dialog offers the duration as a clock

The Log contact dialog MUST show the duration as a clock with Start, Stop and Reset. The agent MUST also be able to type the time. The dialog MUST save the time as an ISO 8601 duration.

#### Scenario: The agent times the call
@e2e exclude partly covered by tests/vitest/contactLogDialog.spec.js 'runs the duration as a clock and saves the time it shows (PqTicketLogContact)' (vitest): the dialog shows the duration as a clock and saves the value it reports as `PT4M23S`. Pressing Start and Stop is the library's CnDurationField and is not driven here.

- GIVEN the Log contact dialog is open on a ticket
- WHEN the agent presses Start, then Stop at 04:23, and saves
- THEN the contact moment MUST store `PT4M23S` as its duration

### Requirement: The ticket's contact dialog keeps a draft

The contact dialog on a ticket SHALL keep what the agent types as a private draft, in the same way and through the same code as the client page's quick log (contact-moments-keep-draft, REQ-CMD2-001 and REQ-CMD2-002): a `ticket` of type `interaction` in OpenRegister's status `draft`, written two seconds after the last change and when the tab goes hidden, visible only to its author, and made definitive on Save under the same id. Opening the dialog on the same ticket again SHALL offer the draft with the time it was last changed, with Restore draft and Discard (board PqTicketLogContact). The dialog's preset channel, direction, time and customer SHALL NOT make a draft on their own.

#### Scenario: The tab closes halfway through a contact on a ticket
@e2e exclude partly covered by tests/vitest/contactLogDialogDraft.spec.js 'offers the draft on its ticket, restores it, and Save finishes the same object' (vitest): the dialog offers the draft saved for that ticket, Restore draft puts the subject, notes, channel and customer back, and Save finishes the same object. The time the draft was last changed is not asserted, and closing and reopening the tab is mounted again rather than driven in a browser.

- GIVEN an agent typed a subject and notes in the ticket's contact dialog
- WHEN the tab closes
- AND the agent opens the contact dialog on the same ticket again
- THEN the dialog offers the unsaved contact moment with the time it was last changed
- AND Restore draft puts the subject and notes back
- AND Save makes the draft the contact moment under the same id

#### Scenario: Discard starts from an empty form
@e2e exclude covered by tests/vitest/contactMomentDraft.spec.js 'discards the draft ticket and starts from an empty form' (vitest): Discard deletes the draft ticket, hides the offer and leaves the form empty with no draft id

- GIVEN the dialog offers a draft
- WHEN the agent presses Discard
- THEN the draft ticket is removed and the form stays as it opened

#### Scenario: Opening the dialog writes nothing

- GIVEN the agent opens the contact dialog and changes nothing
- THEN no draft is written
@e2e exclude covered by tests/vitest/contactLogDialogDraft.spec.js 'writes nothing for a dialog nobody typed in, and one draft once the agent types' (vitest): mounted and left alone for 3 s, the dialog never calls saveObject

### Requirement: The ticket's contact dialog records the result and a transfer

The contact dialog on a ticket MUST offer, as board PqTicketLogContact draws it, whether a phone call was transferred (Yes or No, No by default, shown only while the channel is Phone), a one-line explanation, and the result of the contact: Handled, Referred, Callback request or Escalation, Handled by default. Saving MUST write the result as the ticket's `outcome` (`handled`, `referred`, `callbackRequest`, `escalated`), a filled explanation as its `description`, and for a phone call `channelMetadata.transferred`; another channel MUST NOT write `channelMetadata`. While the channel is Phone the duration clock MUST start by itself. The draft MUST keep the three fields.

#### Scenario: Pieter logs a call he passed on
@e2e exclude covered by tests/vitest/contactLogDialogResult.spec.js 'saves the explanation, the result and the transfer of a call' (vitest): Transferred Yes, the explanation and the result Escalation are saved as `outcome: escalated`, the trimmed `description` and `channelMetadata.transferred` true.

- GIVEN ticket PQ-2026-0417 for Sanne de Vries
- WHEN Pieter logs a phone contact, answers Transferred Yes, types the explanation "Wil weten of de vergunning op tijd rond is" and picks Escalation
- THEN the contact moment is saved with outcome `escalated`, that description and `channelMetadata.transferred` true

#### Scenario: A counter visit has no transfer
@e2e exclude covered by tests/vitest/contactLogDialogResult.spec.js 'asks whether a phone call was transferred, No by default, and only for a call' and 'writes no call metadata and no empty explanation for another channel' (vitest): the Transferred question is not shown for another channel, and the saved moment holds no `channelMetadata`.

- GIVEN the contact dialog is open on a ticket
- WHEN the agent picks the channel Counter
- THEN the Transferred question is not shown
- AND the saved contact moment holds no `channelMetadata`
