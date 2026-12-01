## ADDED Requirements

### Requirement: The kvk story's running call shows its call actions in the header
The kvk example set's manifest delta SHALL give the ticket page, for a ticket of type `interaction` with status `in_progress`, the header buttons Doorverbinden and Terugbelverzoek, and Contactmoment afronden as the primary action, without changing the base manifest's header actions.

#### Scenario: A running call shows the three actions
- GIVEN the kvk set is installed
- AND a ticket with ticketType `interaction` and status `in_progress`
- WHEN its page opens
- THEN Doorverbinden and Terugbelverzoek render as header buttons
- AND Contactmoment afronden renders as the primary button

#### Scenario: Afronden closes the contact moment through its lifecycle
- WHEN the agent clicks Contactmoment afronden
- THEN the ticket takes the lifecycle move `close` and its status becomes `closed`

#### Scenario: Terugbelverzoek creates a callback task for the call
- WHEN the agent saves the Terugbelverzoek form
- THEN a crmTask of type `callbackRequest` is created with the contact moment and its client

#### Scenario: Other tickets and other stories keep their header
- GIVEN a request ticket, or an install without the kvk set
- WHEN its page opens
- THEN none of the three call actions render
