# mail-add-in Specification

## Purpose

A colleague reading a mail in Outlook sees the sender's pipelinq record, adds an
unknown sender as a contact, and logs the mail as a contact moment, without
leaving the mail. From pipelinq matrix row `mail-client-plugin`.

## Requirements

### Requirement: pipelinq serves an Outlook add-in (REQ-MAI-001)

pipelinq SHALL serve an Office add-in manifest and a task pane page for Outlook's
mail read view. The pane SHALL sign in with the colleague's Nextcloud account
through Nextcloud's login flow and SHALL act only with that account's rights.

#### Scenario: A colleague signs in once

- GIVEN the add-in is deployed for the organisation and a colleague opens a mail in Outlook
- WHEN they open the pipelinq pane and sign in with their Nextcloud account
- THEN the pane shows the sender's lookup result
- AND Nextcloud's security settings list an app password for the add-in

### Requirement: The pane shows the sender's record or adds it (REQ-MAI-002)

For the open mail the pane SHALL show the contacts and clients whose address
matches the sender and that the colleague may read, each with Open in pipelinq.
Without a match it SHALL offer Add as contact, prefilled from the sender, and
SHALL suggest an organisation client by mail domain when one matches.

#### Scenario: A known sender

- GIVEN a mail from anna@bakkerij-korenschoof.nl, who is a pipelinq contact
- WHEN the colleague opens the pane
- THEN it shows Anna and her client Bakkerij de Korenschoof with Open in pipelinq

#### Scenario: An unknown sender from a known organisation

- GIVEN a mail from piet@bakkerij-korenschoof.nl, who is not in pipelinq
- WHEN the colleague presses Add as contact and saves
- THEN Piet exists as a contact of Bakkerij de Korenschoof in pipelinq

### Requirement: A mail can be logged as a contact moment (REQ-MAI-003)

The pane SHALL offer Log this mail, which SHALL create a contact moment with
channel email on the chosen record, holding the subject, the date and at most
the first 1,000 characters of the mail.

#### Scenario: Logging a mail on a contact
@e2e exclude covered by OpenMailServiceTest::testLoggingAMailWritesAnInboundEmailContactMoment (phpunit): logMail on contact Anna saves one contact-moment ticket for Anna and her client with channel email, direction inbound and the mail's subject as title, which the ticket schema accepts.

- GIVEN the pane shows contact Anna
- WHEN the colleague presses Log this mail
- THEN ContactDetail of Anna lists a contact moment with channel email and the mail's subject

### Requirement: The pane's calls carry their own credentials (REQ-MAI-004)

The lookup, contact and log calls SHALL be accepted only with an `Authorization`
header (the app password of the login flow), because they skip the CSRF token.
A call on a browser session alone SHALL be refused and SHALL change nothing. A
record the colleague may not read SHALL be left out of a lookup, and a write
that names such a record SHALL answer not found. Add as contact SHALL ask the
right the Contacts page asks.

#### Scenario: Another site cannot ride a colleague's session
@e2e exclude covered by MailAddInControllerTest::testACallWithoutItsOwnCredentialsDoesNothing (phpunit): lookup, contact and log on a signed-in session without an Authorization header each answer 403 and OpenMailService is never called, so no contact moment is written

- GIVEN a colleague is signed in to Nextcloud in their browser
- WHEN a page on another site posts to the log call without an `Authorization` header
- THEN the call answers 403 and no contact moment exists

#### Scenario: A record the colleague may not read takes no contact moment
@e2e exclude covered by OpenMailServiceEdgeCasesTest::testEachRefusalSaysWhatIsWrongAndWritesNothing ('log on an unreadable record') and MailAddInControllerTest::testLoggingAMailAnswersAndRefuses (phpunit): logging a mail on a record the reader cannot return throws OutOfBoundsException and saves nothing; the log endpoint answers that refusal with 404

- GIVEN a contact the colleague may not read
- WHEN the pane logs a mail on that contact
- THEN the call answers 404 and no contact moment exists

