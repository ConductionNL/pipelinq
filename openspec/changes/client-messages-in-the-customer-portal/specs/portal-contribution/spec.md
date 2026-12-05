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

### Requirement: a client replies to a message, with files, in the customer portal (REQ-CMP-003)

The customer contribution MUST declare an endpoint row action on the `myMessages` inbox that lets
the client reply to one of their own portal messages, with up to five files. The receiver MUST
take the client only from the verified portal assertion (`clientRef`), MUST refuse a message that
is not a portal interaction on that client (404, nothing written), and MUST write the reply as a
new inbound portal interaction on the same client: linked to the conversation through
`parentTicket` (the replied message's own parent, or the message itself when it opens the
conversation), with the message's lead, assignee, category and portal about line and filter chip,
`portalSender` "Jij", read at the moment it was sent, and status `new` so the staff member it
reaches sees it as open in Pipelinq. Each file MUST pass the same type and size checks as a file on
a portal request and is stored on the reply; a refused file refuses the whole reply before
anything is written.

#### Scenario: Wilma replies to Kees with a photo

- GIVEN Wilma Brands signed in to Mijn Zuidwaard and Kees's message about the installation
- WHEN she replies "De meterkast is vrij" with a photo of the meter cupboard
- THEN an inbound portal interaction on Wilma's client record holds her text and the photo
- AND it names Kees's message as its parent ticket, Kees as assignee and status new

#### Scenario: another client's message

- GIVEN a portal account whose `clientRef` is not the message's client
- WHEN it sends a reply to that message
- THEN the reply is refused as not found and nothing is written

### Requirement: a conversation reads as one thread in the customer portal (REQ-CMP-004)

The `myMessages` inbox MUST name `parentTicket` as its `threadField` and project it, so the portal
lists a conversation once, by its newest message, and shows its other messages under the opened one
("Eerder in dit gesprek"). A message that opens a conversation has no `parentTicket`; every later
message of it, staff's and the client's own reply alike, names that first message. The Zuidwaard
example set MUST put Wilma's question of 30 November and Kees's answer of 1 December in the
conversation of Kees's message of today.

#### Scenario: Wilma opens Kees's message

- GIVEN the Zuidwaard example set is installed and Wilma Brands signed in to Mijn Zuidwaard
- WHEN she opens Berichten
- THEN she reads six conversations, Kees's of today among them once
- AND opening it shows Kees on 1 December and her own question of 30 November under "Eerder in dit gesprek"
