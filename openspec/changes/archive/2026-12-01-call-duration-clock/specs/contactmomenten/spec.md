## ADDED Requirements

### Requirement: A call's duration reads as a clock

The contact moment page SHALL show a ticket's ISO-8601 `duration` as a clock: `mm:ss`, or `h:mm:ss` when the call ran
an hour or longer. A duration that is not ISO-8601 SHALL show as stored.

#### Scenario: A four-minute call
- **GIVEN** a contact moment with `duration` `PT4M12S`
- **WHEN** the agent opens it
- **THEN** the duration SHALL read `04:12`

#### Scenario: A free-text duration
- **GIVEN** a contact moment with `duration` `15 minutes`
- **THEN** the duration SHALL read `15 minutes`
