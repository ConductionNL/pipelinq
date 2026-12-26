## ADDED Requirements

### Requirement: The conversation names the handler in full

A request's conversation SHALL name the sender of the handler's answers by the full display name of the latest entry in the ticket's `assignments`, when the first word of that name equals the ticket's `handlerName`. Without assignments, or when the latest assignment is not the current handler, it SHALL name `handlerName`. A `portalSender` set on the ticket SHALL win over both. A user id SHALL never be a sender.

#### Scenario: The handler's answer carries the full name
@e2e exclude covered by RequestConversationTest::testTheConversationNamesTheHandlerInFull (phpunit)
- **GIVEN** a request with `handlerName` "Jules" whose latest assignment is "Jules Bakker"
- **WHEN** the organisation reads the conversation
- **THEN** the handler's answer is sent by "Jules Bakker"

#### Scenario: An assignment of someone else is not used
@e2e exclude covered by RequestConversationTest::testTheConversationNamesTheHandlerInFull (phpunit)
- **GIVEN** a request with `handlerName` "Jules" whose latest assignment is "Noor de Vries"
- **WHEN** the organisation reads the conversation
- **THEN** the handler's answer is sent by "Jules"
