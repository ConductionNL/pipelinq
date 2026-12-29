## MODIFIED Requirements

### Requirement: Citizen Status Notification

The system MUST be able to notify citizens about the status of their callback request by e-mail
to the client's address, declared as OpenRegister notification rules on `crmTask` that ship
switched off. Internal details (agent name, department, priority, description, the agent's result
text) MUST be excluded from citizen notifications.

**Feature tier**: V1
**Source**: Merged from archived terugbel-taakbeheer spec (2026-05-24); built in change callback-citizen-notifications

#### Scenario: Notify citizen that callback is scheduled
@e2e exclude covered by CallbackCitizenNotificationsTest::testNoMessageCarriesInternalDetails (phpunit): the created rule filtered on callbackRequest mails clientId.email, its message carries the preferred time slot and no internal field.

- **GIVEN** the rule `callbackScheduledCitizen` is switched on
- **WHEN** a callback request is created for client "Jan de Vries" with a preferred time slot
- **THEN** Jan's e-mail address receives "We bellen je terug" with the time slot
- **AND** the message names no agent, department or priority

#### Scenario: Notify citizen that callback was attempted
@e2e exclude covered by CallbackServiceTest::testAddAttemptKeepsTheLatestAttemptAsPlainFields and CallbackCitizenNotificationsTest::testTheTriggersNameTheirMoment (phpunit): an attempt writes lastAttemptAt/lastAttemptResult, and the rule fires when lastAttemptAt changes with an unsuccessful result.

- **GIVEN** the rule `callbackAttemptedCitizen` is switched on
- **WHEN** an agent logs the attempt "niet_bereikbaar"
- **THEN** the citizen receives "We hebben je geprobeerd te bellen", which points to the phone number and opening hours

#### Scenario: Notify citizen that callback is completed
@e2e exclude covered by CallbackCitizenNotificationsTest::testTheTriggersNameTheirMoment (phpunit): the completed rule is an updated rule on status == completed filtered on callbackRequest.

- **GIVEN** the rule `callbackCompletedCitizen` is switched on
- **WHEN** an agent completes a callback request
- **THEN** the citizen receives "Je terugbelverzoek is afgehandeld"
- **AND** completing a follow-up task sends nothing

#### Scenario: The rules ship switched off
@e2e exclude covered by CallbackCitizenNotificationsTest::testEachRuleMailsTheClientAndShipsSwitchedOff (phpunit): all three rules use the email channel, the clientId.email recipient and enabled false.

- **GIVEN** a fresh install
- **WHEN** a callback request is created
- **THEN** no e-mail goes to the citizen until a municipality switches the rules on
