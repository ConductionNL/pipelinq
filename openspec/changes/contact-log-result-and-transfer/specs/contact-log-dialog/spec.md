# contact-log-dialog Specification (delta)

## ADDED Requirements

### Requirement: The ticket's contact dialog records the result and a transfer

The contact dialog on a ticket MUST offer, as board PqTicketLogContact draws it, whether a phone call was transferred (Yes or No, No by default, shown only while the channel is Phone), a one-line explanation, and the result of the contact: Handled, Referred, Callback request or Escalation, Handled by default. Saving MUST write the result as the ticket's `outcome` (`handled`, `referred`, `callbackRequest`, `escalated`), a filled explanation as its `description`, and for a phone call `channelMetadata.transferred`; another channel MUST NOT write `channelMetadata`. While the channel is Phone the duration clock MUST start by itself. The draft MUST keep the three fields.

#### Scenario: Pieter logs a call he passed on
@e2e exclude unit; tests/vitest/contactLogDialogResult.spec.js covers the fields, the save and the draft

- GIVEN ticket PQ-2026-0417 for Sanne de Vries
- WHEN Pieter logs a phone contact, answers Transferred Yes, types the explanation "Wil weten of de vergunning op tijd rond is" and picks Escalation
- THEN the contact moment is saved with outcome `escalated`, that description and `channelMetadata.transferred` true

#### Scenario: A counter visit has no transfer
@e2e exclude unit; tests/vitest/contactLogDialogResult.spec.js

- GIVEN the contact dialog is open on a ticket
- WHEN the agent picks the channel Counter
- THEN the Transferred question is not shown
- AND the saved contact moment holds no `channelMetadata`
