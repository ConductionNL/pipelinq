# portal-contribution: client messages in the customer portal

## ADDED Requirements

### Requirement: a client reads their messages in the customer portal (REQ-CMP-001)

The customer contribution MUST declare a `kind: inbox` collection over the client's portal
interactions: tickets with `ticketType` interaction and `channel` portal whose `client` is the
client the portal account names (`clientRef`). It MUST project only the message's own fields
(title, text, moment, direction and the `portal*` fields), never the assignee, notes or call
internals. The portal reads the sender from `portalSender`, the about line and its link from
`portalAbout` and `portalAboutLink`, the filter chip from `portalTab`, and treats a message without
`portalReadAt` as new.

#### Scenario: Wilma opens Berichten

- GIVEN Wilma Brands signed in to Mijn Zuidwaard
- WHEN she opens Berichten
- THEN she reads the portal messages on her own client record, newest first
- AND a phone call or visit logged on her record does not show
- AND a message she has not opened counts in the badge

### Requirement: the Zuidwaard example set carries Wilma's messages (REQ-CMP-002)

The Zuidwaard example set MUST give Wilma Brands the six conversations of board zuidwaard/PtMessages,
the newest message of each: Kees today about the installation and Joost yesterday about the ISDE
subsidy (both unread), Femke about invoice 2026-0944, two from planning and her own question,
answered by Joost.

#### Scenario: the badge

- GIVEN the Zuidwaard example set is installed
- WHEN Wilma signs in
- THEN her messages badge reads 2
