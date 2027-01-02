# inbound-ticket-intake Specification

## Purpose

A message from outside becomes a ticket in the Queue, next to mail and phone,
and an administrator routes new tickets to the right team by rules they manage
themselves. From pipelinq matrix rows `cm-social-media` and `req-mail-routing`.

## Requirements

### Requirement: An inbound message becomes a ticket in the Queue (REQ-ITQ-001)

The system SHALL turn an inbound WhatsApp message, SMS, mail to a ticket
mailbox, Facebook page message or Instagram message into a ticket of type
request with its channel, its sender, the matched client or contact, status
new and no assignee. The ticket SHALL appear in the Queue. An opt-in or opt-out
keyword message SHALL NOT open a ticket.

#### Scenario: A WhatsApp question lands in the Queue
@e2e exclude covered by tests/Unit/Service/InboundTicketServiceTest.php::testANewThreadOpensOneUnassignedRequestTicket (phpunit): a first WhatsApp message on a conversation opens one ticket of type request, status new, with channel whatsapp, the contact and the sender, and no assignee. The Queue page listing it is not driven.

- GIVEN no open ticket for the WhatsApp conversation with contact Fatima
- WHEN Fatima sends "Is my permit ready?" on WhatsApp
- THEN the Queue shows a new request ticket with channel whatsapp for Fatima
- AND nobody is assigned to it

#### Scenario: A STOP message opens no ticket
@e2e exclude covered by tests/Unit/Service/WhatsAppAdapterTest.php::testKeywordsOpenNoTicket and ::testAStopFromAKnownContactIsRecordedOnTheContact (phpunit): a STOP or START keyword never reaches the ticket intake, and a STOP from a known contact is recorded as an opt-out on the contact.

- GIVEN a contact who writes STOP on WhatsApp
- WHEN the message arrives
- THEN the opt-out is recorded
- AND no ticket is created

### Requirement: A follow-up stays on its ticket (REQ-ITQ-002)

A message on the same WhatsApp or SMS conversation, the same mail thread or
the same social conversation SHALL be added to the open ticket for that thread
instead of opening a new one. A follow-up on a ticket that is awaiting the
customer SHALL move it to in progress. When the earlier ticket is closed, a new
message SHALL open a new ticket.

#### Scenario: A client replies to the same mail thread
@e2e exclude partly covered by tests/Unit/Service/MailIntake/MailIntakeServiceTest.php::testTwoMessagesInOneThreadGoToTheIntakeOnOneThreadKey and ::testTheCursorAdvancesToTheNewestMessageAndTheMailIsLinkedToItsTicket (phpunit): two mails of one thread go to the intake on the same thread key, and the mail is linked to its ticket; the intake then adds a follow-up to the open ticket (REQ-ITQ-002 scenario below). The Queue showing one ticket is not driven.

- GIVEN an open ticket created from a mail with subject "Invoice 2026-114"
- WHEN the client replies in the same mail thread
- THEN the Queue still shows one ticket for that thread
- AND the reply is linked to that ticket

#### Scenario: A reply to a question moves the ticket back to work
@e2e exclude covered by InboundTicketServiceTest::testAFollowUpStaysOnItsTicketAndMovesItBackToWork (phpunit): a message on the same conversation as a ticket awaiting the customer lands on that ticket and sets it in_progress (the intake is the same for every messaging channel)

- GIVEN a WhatsApp ticket in status awaiting customer
- WHEN the contact answers on the same conversation
- THEN the ticket status is in progress

### Requirement: An administrator names the ticket mailboxes (REQ-ITQ-003)

The admin settings SHALL let an administrator choose Nextcloud Mail accounts as
ticket mailboxes. The system SHALL read new mail in the inbox of each ticket
mailbox, match the sender to a client or contact by address or domain, and
link the mail to its ticket. Mail sent from a ticket mailbox's own address
SHALL NOT open a ticket. Only an administrator SHALL change the list.

#### Scenario: Mail to the service address becomes a ticket

- GIVEN the Mail account for service@gemeente.nl is a ticket mailbox
- AND a client with the address info@bakkerij.nl
- WHEN that client mails service@gemeente.nl
- THEN within five minutes the Queue shows a request ticket with channel email linked to that client

#### Scenario: A colleague cannot change the ticket mailboxes
@e2e exclude covered by MailIntakeAdminControllerTest::testANonAdminIsRefusedBothCalls (phpunit): a non-admin's read and save of the ticket mailbox accounts both answer 403 and the account list is never read or changed

- GIVEN a user without administrator rights
- WHEN they call the ticket mailbox account list
- THEN the server refuses with 403

### Requirement: Facebook and Instagram messages reach the Queue (REQ-ITQ-004)

For each connected Facebook page and Instagram business account, the system
SHALL read new conversations through the credential broker and pass each new
visitor message to the intake. When the broker or the network refuses, the
account SHALL show the reason.

#### Scenario: A Facebook message lands in the Queue
@e2e exclude partly covered by tests/Unit/Service/Social/SocialInboxServiceTest.php::testANewVisitorMessageReachesTheIntakeOnItsConversation (phpunit): a visitor message on a Facebook page reaches the ticket intake with channel facebook, the text and the visitor's name, and the account shows it is receiving. The ticket and the Queue are not driven here.

- GIVEN a connected Facebook page whose messaging permission is approved
- WHEN a visitor sends the page "Are you open on Saturday?"
- THEN the Queue shows a request ticket with channel facebook and the visitor's name

#### Scenario: A page without messaging permission says so
@e2e exclude covered by tests/Unit/Service/Social/SocialInboxServiceTest.php::testARefusalLandsInMessagingStatusAndLeavesStatusAlone (phpunit): Meta's refusal is stored as the account's messaging status and reason, its own status stays active, and no message reaches the intake, so no ticket is created. The Social accounts page showing the reason is not driven.

- GIVEN a connected Facebook page whose messaging permission Meta has not approved
- WHEN the inbox job runs
- THEN the Social accounts page shows Meta's refusal on that account
- AND no ticket is created

### Requirement: An administrator routes new tickets by rules (REQ-ITQ-005)

The system SHALL ship a flow that sets the category and priority of a new
inbound ticket from an ordered table of rules on channel, sender address,
sender domain, mailbox and client segment. The flow SHALL be off until an
administrator adopts it. A Routing rules page SHALL let an administrator add,
reorder and remove rules and SHALL show OpenRegister's refusal of a rule it
cannot run. Each routed ticket SHALL record which rule matched.

#### Scenario: Mail from a partner domain goes to its team

- GIVEN an adopted routing flow with the rule "sender domain kadaster.nl sets category Registratie and priority high"
- WHEN mail from someone@kadaster.nl arrives in a ticket mailbox
- THEN the new ticket has category Registratie and priority high
- AND the ticket records the rule that matched

#### Scenario: A team opens its part of the Queue

- GIVEN open unassigned tickets in the categories Registratie and Belastingen
- WHEN a team member opens the Queue and picks the category Registratie
- THEN only the Registratie tickets are listed

#### Scenario: Routing is off until someone switches it on

- GIVEN a fresh installation
- WHEN mail arrives in a ticket mailbox
- THEN the ticket lands in the Queue with no category
- AND the Routing rules page offers to switch routing on

### Requirement: An agent answers a social media message from its ticket (REQ-ITQ-006)

The ticket of a Facebook or Instagram message SHALL let an agent write a reply that is sent on the same conversation and logged on the ticket.

#### Scenario: Replying to a Facebook message

- GIVEN a ticket that came from a Facebook page message
- WHEN an agent writes a reply on the ticket and sends it
- THEN the visitor receives the reply in the same Facebook conversation
- AND the reply is logged on the ticket

### Requirement: A ticket from a known sender names its contact and client (REQ-ITQ-007)

A ticket created from a public web form (it carries a `reporterEmail`) or by mail intake SHALL name the contact whose e-mail address equals the sender's, ignoring case, and that contact's client, so the client's portal shows the ticket. Only an exact address SHALL link. An address that two or more contacts share SHALL link no contact and SHALL be logged. An unknown sender SHALL leave `contact` and `client` empty and SHALL NOT create a contact or a client; the reporter fields are kept as submitted. A contact or client the ticket already names SHALL be kept.

#### Scenario: The support form from a known contact
@e2e exclude covered by tests/Unit/Listener/SubmittedTicketListenerTest.php::testAWebFormTicketFromAKnownSenderNamesItsContactAndClient (phpunit, run green locally)
- **GIVEN** a contact with the address jan@klant.nl whose client is Klant B.V.
- **WHEN** a visitor submits `website-support` with the address Jan@Klant.nl
- **THEN** the ticket names that contact and Klant B.V.

#### Scenario: Mail from a known contact
@e2e exclude covered by tests/Unit/Service/MailIntake/MailIntakeServiceTest.php::testMailFromAKnownContactNamesTheContactAndItsClient (phpunit, run green locally)
- **GIVEN** a contact with the address jan@klant.nl whose client is Klant B.V.
- **WHEN** jan@klant.nl mails a ticket mailbox
- **THEN** the ticket names that contact and Klant B.V.

#### Scenario: An unknown sender
@e2e exclude covered by tests/Unit/Listener/SubmittedTicketListenerTest.php::testAWebFormTicketFromAnUnknownSenderStaysUnlinkedAndCreatesNoContact and tests/Unit/Service/MailIntake/MailIntakeServiceTest.php::testMailFromAnUnknownSenderLinksNothingAndCreatesNoContact (phpunit, run green locally)
- **WHEN** a visitor whose address no contact has submits `website-support`
- **THEN** the ticket names no contact and no client, and no contact or client is created

#### Scenario: Two contacts share the address
@e2e exclude covered by tests/Unit/Listener/SubmittedTicketListenerTest.php::testTwoContactsWithTheSenderAddressLinkNothingAndAreLogged and tests/Unit/Service/MailIntake/MailIntakeServiceTest.php::testMailFromAnAddressTwoContactsShareLinksNoContact (phpunit, run green locally)
- **GIVEN** two contacts with the address info@klant.nl
- **WHEN** info@klant.nl submits `website-support` or mails a ticket mailbox
- **THEN** the ticket names no contact and the ambiguity is logged
