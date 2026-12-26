# Delta: portal-contribution (one-portal-client-claim)

## ADDED Requirements

### Requirement: every pipelinq portal declaration reads the client from the one client claim

Every collection and action pipelinq contributes to a portal that scopes on the client MUST read the
client from the claim `clientId` in pipelinq's claim namespace (`claims.pipelinq.clientId`): the
claim portaliq's client link writes when a portal account signs in, and the one the client
audience's collections already read. No declaration MAY scope on a second name for the same client
(such as `clientRef`), because an account carries only the claim the link wrote and a collection on
another name reads nothing. A receiver that takes the client from the verified portal assertion
MUST read that same claim.

#### Scenario: Berichten on Mijn Conduction shows the seeded messages
@e2e exclude covered by PortalContributionProviderTest::testEveryClientScopeReadsTheOneClientClaim (phpunit): every scopeClaim of the client and customer contributions is clientId, contactId or customerUid, never clientRef.
- GIVEN a portal account whose client link wrote `claims.pipelinq.clientId`
- AND portal messages seeded on that client
- WHEN the account opens Berichten
- THEN the `myMessages` inbox reads those messages, because it scopes on `clientId`

## MODIFIED Requirements

### Requirement: A client accepts their own quote in the portal

Pipelinq MUST contribute to the `customer` audience a collection `myQuotes` of the quotes (`salesQuote`) whose `client` is the client the portal account names (`clientId`), a page `quotes` that lists them with the one opened, and an endpoint action `acceptQuote` on a quote of that collection whose status is `sent`. The action MUST ask three statements as required ticks and the client's name as a signature. The receiver (`POST /api/portal/quotes/accept`) MUST take the subject and the client only from portaliq's verified assertion, MUST answer 404 for a quote whose `client` is not that client, 409 for a quote that is not `sent` and 422 for a missing statement or a blank name, and otherwise MUST store `acceptedName`, `acceptedAt` and `acceptedStatements` (in the words on the form) and move the quote along its lifecycle's `accept` transition, approved by pipelinq.

The collection MUST declare `openedAtField: openedAt`, so portaliq writes the first moment the client opens a quote (portaliq's portal-contribution-contract requirement "A collection may record when its owner first opened a record") and the lead and quote pages read when the client opened it.

#### Scenario: Ahmed accepts quote OFF-2026-0141 in Mijn Zuidwaard
@e2e exclude covered by PortalQuoteAcceptanceTest::testTheClientsOwnSentQuoteIsAccepted (phpunit): the sent quote is saved with acceptedName, acceptedAt and the three statements, then the accept transition runs.
- GIVEN Ahmed Benali's portal account names his client and quote OFF-2026-0141 is sent to him
- WHEN he opens Offertes, opens the quote, ticks the three statements, types his name and chooses "Akkoord geven op deze offerte"
- THEN the quote is accepted, with his name, the moment and the three statements, as board zuidwaard/PtQuoteAccept

#### Scenario: Another client's quote stays out of reach
@e2e exclude covered by PortalQuoteForeignClientTest::testAnotherClientsQuoteIsNotFoundAndNothingIsWritten (phpunit): a quote of another client answers 404 with no save and no transition.
- GIVEN a quote whose client is someone else
- WHEN its id is sent to the receiver under Ahmed's assertion
- THEN the answer is 404 and nothing is written

#### Scenario: Ahmed's first open of his quote is recorded once
- GIVEN quote OFF-2026-0141 has no `openedAt`
- WHEN Ahmed Benali opens it in Mijn Zuidwaard, and opens it again later
- THEN `openedAt` holds the moment of the first open and the second open leaves it

### Requirement: a client reads their messages in the customer portal (REQ-CMP-001)

The customer contribution MUST declare a `kind: inbox` collection over the client's portal
interactions: tickets with `ticketType` interaction and `channel` portal whose `client` is the
client the portal account names (`clientId`). It MUST project only the message's own fields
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

### Requirement: a client replies to a message, with files, in the customer portal (REQ-CMP-003)

The customer contribution MUST declare an endpoint row action on the `myMessages` inbox that lets
the client reply to one of their own portal messages, with up to five files. The receiver MUST
take the client only from the verified portal assertion (`clientId`), MUST refuse a message that
is not a portal interaction on that client (404, nothing written), and MUST write the reply as a
new inbound portal interaction on the same client: linked to the conversation through
`parentTicket` (the replied message's own parent, or the message itself when it opens the
conversation), with the message's lead, assignee, category and portal about line and filter chip,
`portalSender` "Jij", read at the moment it was sent, and status `new` so the staff member it
reaches sees it as open in Pipelinq. Each file MUST pass the same type and size checks as a file on
a portal request and is stored on the reply; a refused file refuses the whole reply before
anything is written.

#### Scenario: Wilma replies to Kees with a photo
@e2e exclude covered by PortalMessageReplyTest::testWilmaRepliesToKeesWithAPhoto (phpunit): the reply is saved as an inbound portal interaction on her client with her text, parentTicket msg-kees, assignee kees, status new and the photo id.

- GIVEN Wilma Brands signed in to Mijn Zuidwaard and Kees's message about the installation
- WHEN she replies "De meterkast is vrij" with a photo of the meter cupboard
- THEN an inbound portal interaction on Wilma's client record holds her text and the photo
- AND it names Kees's message as its parent ticket, Kees as assignee and status new

#### Scenario: another client's message
@e2e exclude covered by PortalMessageReplyTest::testAnotherClientsMessageIsNotFound (phpunit): a message of another client answers not_found and nothing is saved or checked.

- GIVEN a portal account whose `clientId` is not the message's client
- WHEN it sends a reply to that message
- THEN the reply is refused as not found and nothing is written
