## MODIFIED Requirements

### Requirement: A client reads the status timeline of one organisation ticket

A ticket SHALL record each status it takes, with the moment and without who
changed it, in `statusChanges`, on every save that changes the status. The
`clientRequests` collection SHALL declare a `timeline` provider that returns
the opened request's `statusChanges` as timeline entries, and SHALL NOT
project `statusChanges`, `assignee` or `notes` (`priority` is projected on purpose: change client-request-priority).
A ticket SHALL also record each handler it is given, by display name with the
moment and never the user id, in `assignments`; the timeline SHALL merge those
as "Toegewezen aan <name>", oldest first (board conduction/PtTicket).
Each entry SHALL keep its Dutch words in `message` and SHALL carry its English
words in `messages.en`: the status in English, and "Assigned to <name>" for a
handler, so the portal can show the page language's words.

#### Scenario: Assignment event in English
@e2e exclude covered by RequestConversationTest::testTheTimelineCarriesItsEnglishWords (phpunit): the entry for Sam Pieters reads 'Toegewezen aan Sam Pieters' with messages.en 'Assigned to Sam Pieters'; the portal's choice of language is portaliq's

- **GIVEN** a ticket that was given to a handler
- **WHEN** the signed-in client opens its page with `lang=en`
- **THEN** the timeline entry reads "Assigned to <name>"

#### Scenario: Status events in English
@e2e exclude covered by RequestConversationTest::testTheTimelineCarriesItsEnglishWords and PortalContributionProviderTest::testEveryTicketStatusHasEnglishWords (phpunit): every Dutch status label has English words, and each status entry carries them in messages.en

- **GIVEN** a ticket whose status changed
- **WHEN** the page is opened with `lang=en`
- **THEN** the timeline entry names the status in English (Received, In progress, Waiting for you, Resolved, Closed)

#### Scenario: Dutch unchanged
@e2e exclude covered by RequestConversationTest::testOnlyAskedLanguagesAreWorded and RequestConversationTest::testTheTimelineNamesEachHandlerBetweenTheStatuses (phpunit): `message` keeps 'Ontvangen' and 'Toegewezen aan Sam Pieters'

- **GIVEN** the same ticket in Dutch
- **WHEN** the page is opened
- **THEN** the entries read as before ("Toegewezen aan <name>", "In behandeling")
