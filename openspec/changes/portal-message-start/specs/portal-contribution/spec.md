## ADDED Requirements

### Requirement: a client starts a conversation in the customer portal (REQ-CMP-009)
The client contribution SHALL declare an endpoint action `sendMessage` (subject, text, up to five files)
that writes a new inbound portal interaction on the client signed into the assertion, in the client's
own organisation, with `occurredAt` and `portalReadAt` set to now and `portalSender` "Jij", opening a
conversation of its own (board conduction/PtMessages "Nieuw bericht"). A reference that names no client
SHALL answer 404 and write nothing; a message without subject or text SHALL answer 422.

#### Scenario: Fatima writes to her team
- GIVEN Fatima is signed in to Mijn Conduction for Gemeente Zuiddrecht
- WHEN she sends "Vraag over de upgrade" with a short text
- THEN a portal interaction on Zuiddrecht's client holds it, and it shows in her messages as read
- @e2e exclude covered by PortalMessageStartTest (phpunit)
