## ADDED Requirements

### Requirement: A ticket from a known sender names its contact and client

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
