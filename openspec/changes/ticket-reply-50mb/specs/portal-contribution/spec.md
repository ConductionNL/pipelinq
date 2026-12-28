## ADDED Requirements

### Requirement: A ticket reply takes one file of up to 50 MB

The `replyToRequest` action's `attachmentIds` field SHALL take one optional file of at most 50 MB.
A new request's `attachmentIds` SHALL keep a limit of 20 MB per file.

#### Scenario: Reply with a log file
@e2e exclude covered by PortalTicketReplyTest::testAReplyTakesOneFileOfUpToFiftyMegabytes (phpunit); portaliq's file policy refuses a larger file
- **GIVEN** ticket T-2026-0871 waits on Fatima
- **WHEN** she replies with a zip file of 30 MB
- **THEN** the reply and the file are added to the conversation, and the ticket no longer waits on her

#### Scenario: A file over the limit is refused
@e2e exclude covered by PortalTicketReplyTest::testAReplyTakesOneFileOfUpToFiftyMegabytes (phpunit) and portaliq's PortalFileFieldPolicy, which refuses a file above maxSizeMb
- **GIVEN** the reply form on a ticket
- **WHEN** Fatima picks a file of 60 MB
- **THEN** the form says the file is larger than 50 MB and sends nothing
