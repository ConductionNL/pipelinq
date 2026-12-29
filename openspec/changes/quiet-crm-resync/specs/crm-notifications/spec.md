# Delta: crm-notifications

## ADDED Requirements

### Requirement: A lead or ticket written by a quiet flow run tells nobody
A pipelinq listener that notifies a person on an OpenRegister object event SHALL do nothing when the event reports `isQuiet()` true, and SHALL notify as before otherwise.

#### Scenario: A re-imported lead notifies nobody
- GIVEN a lead with an assignee written by a quiet flow run
- WHEN `ObjectEventListener` handles it
- THEN no notification and no activity entry is made
- @e2e exclude {listener seam; PHPUnit ObjectEventListenerTest::testAQuietlyWrittenLeadNotifiesNobody}

#### Scenario: A re-imported completed ticket is not surveyed
- GIVEN a quiet update that completes a ticket
- WHEN `SurveyDispatchListener` handles it
- THEN no invitation is queued
- @e2e exclude {listener seam; PHPUnit SurveyDispatchListenerTest::testAQuietlyCompletedTicketQueuesNoInvitation}

#### Scenario: A re-imported answer tells nobody
- GIVEN a quiet update that marks a question answered
- WHEN `QuestionAnsweredListener` handles it
- THEN no notice is sent
- @e2e exclude {listener seam; PHPUnit QuestionAnsweredListenerTest::testAQuietlyAnsweredTicketTellsNobody}

#### Scenario: The regular sync still notifies
- GIVEN an ordinary create
- WHEN `ObjectEventListener` handles it
- THEN the handler runs
- @e2e exclude {unchanged behaviour; PHPUnit ObjectEventListenerTest::testAnOrdinaryCreateReachesTheHandler}
