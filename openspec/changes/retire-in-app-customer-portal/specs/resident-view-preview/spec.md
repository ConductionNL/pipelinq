# resident-view-preview Specification (delta)

## MODIFIED Requirements

### Requirement: A request ticket previews the resident's view (REQ-RVP-001)

TicketDetail SHALL show, on a request ticket, a section with the fields the
client portal shows for that ticket, built by the same code that serves the
portal (pipelinq's portal contribution). The section SHALL state that every
other field stays internal, and SHALL NOT appear on complaint or interaction
tickets. pipelinq has no portal of its own any more, so the section has no
panel for one.

#### Scenario: A KCC employee checks the answer before setting awaiting customer

- GIVEN a KCC employee on the TicketDetail page of a request ticket that belongs to an organisation, with an internal note and a message to the customer, and portaliq installed
- WHEN they scroll to What the resident sees
- THEN they read the title, status and the message to the customer as the organisation's contact will in portaliq
- AND the internal note is not in the section
- AND a line says everything else on this ticket stays internal

#### Scenario: A complaint ticket has no preview

- GIVEN a KCC employee on the TicketDetail page of a complaint ticket
- WHEN the page loads
- THEN no What the resident sees section is shown

## REMOVED Requirements

### Scenario: The handler's name follows the portal setting
**Reason**: The preview no longer draws an in-app portal panel, so there is no handler name to show or hide there.
