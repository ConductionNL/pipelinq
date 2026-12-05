## ADDED Requirements

### Requirement: Suggested agents appear only where a ticket can be routed
The ticket page SHALL show the suggested agents section for a ticket that can be routed, and SHALL NOT show it for a contact moment (ticketType `interaction`). A colleague whom the suggestions API refuses (403) SHALL see no suggestions rather than an error.

#### Scenario: A contact moment shows no suggested agents
- GIVEN a ticket with ticketType `interaction`
- WHEN its page opens
- THEN the Suggested agents section is not rendered

#### Scenario: A request still shows suggested agents
- GIVEN a ticket with ticketType `request`
- WHEN its page opens
- THEN the Suggested agents section is rendered

#### Scenario: A refused colleague sees no error
- GIVEN the suggestions API answers 403
- WHEN the panel loads
- THEN no alert is shown and the panel shows its empty state
