# contact-history-by-phone Specification

## Purpose

Tickets and contact moments are found by phone number however it was typed,
and an unknown caller's earlier contacts are shown to the agent. From pipelinq
matrix rows `cm-history-by-phone` and `req-phone-format`.

## Requirements

### Requirement: An unknown caller's earlier contacts are shown (REQ-CHP-001)

When an incoming call matches no contact or client, the intake screen SHALL list
the earlier contact moments and tickets from that number that the agent may
read, newest first, each linking to its record.

#### Scenario: A caller who never left a name calls again

- GIVEN two contact moments from +31612345678 last month, not linked to any contact
- WHEN that number calls a KCC agent and no contact matches
- THEN the intake screen lists the two earlier contact moments with their dates and subjects

@e2e exclude covered by tests/vitest/newContactIntakeHistory.spec.js 'lists both earlier contact moments of a caller who never left a name, with date and subject' (vitest): for +31612345678 the intake dialog lists two unlinked contact moments from November, each with its subject and its date; dropping the date from the history line fails it.

#### Scenario: A first-time caller

@e2e exclude covered by tests/vitest/newContactIntakeHistory.spec.js 'says there are no earlier contacts for a first-time caller' (vitest): with no earlier tickets or moments the intake screen reads 'There are no earlier contacts from this number.'
- GIVEN no ticket or contact moment with the caller's number
- WHEN the number calls
- THEN the intake screen says there are no earlier contacts from this number

### Requirement: A ticket is found by phone number however it was typed (REQ-CHP-002)

The Tickets list SHALL treat a search that is a phone number as a phone search,
SHALL normalise it the way the screen pop does, and SHALL find tickets whose
stored number matches in E.164 or by its last nine digits. The page SHALL say it
searched by phone number.

#### Scenario: A KCC agent types the number with a leading zero and spaces
@e2e exclude covered by tests/e2e/phone-history.spec.ts ("the Tickets list searches a typed number as a phone number (REQ-CHP-002)", playwright, which types a number the way an agent does and sees the note and the matching contact moments) and by tests/vitest/ticketPhoneSearch.spec.js ("searches a typed number as the normalised phoneE164 with the note", vitest): a typed number is normalised on the server and searched as phoneE164 with the line "Searching by phone number". Dropping the note fails the vitest test

- GIVEN a contact moment stored with number +31612345678
- WHEN a KCC agent types 06 1234 5678 in the Tickets search box
- THEN that contact moment is in the results
- AND the page says it is searching by phone number

#### Scenario: A web enquiry number typed with dashes is found
@e2e exclude covered by TicketPhoneE164ListenerTest::testAnEnquiryTicketGetsTheTypedNumber and PhoneHistoryServiceTest::testAnOlderTicketIsAPossibleMatchInDateOrder (phpunit): a web enquiry typed 06-12345678 is stored with phoneE164 +31612345678, and a search for '+31 6 12345678' filters on that number and lists the ticket; PhoneHistoryServiceTest::testEveryWayOfTypingFindsTheTicket covers the dashed typing.

- GIVEN a ticket created from a web enquiry where the resident typed 06-12345678
- WHEN an agent searches +31 6 12345678
- THEN that ticket is in the results
