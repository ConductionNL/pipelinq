---
status: in-progress
---

# Portal Contribution Specification

**Spec refs**: hydra ADR-046 (portaliq external portal, contract v2), ADR-005 (server-derived subject), ADR-022 (apps consume OR abstractions)
**Change**: `openspec/changes/portal-contribution/` (Wave 1 — tracking issue Conduction/pipelinq#343; requirement text below mirrors the in-flight change delta and is authoritative once the change archives)

## Purpose

Declare pipelinq's contribution to portaliq, the ONE shared external portal for
people without Nextcloud accounts: which OpenRegister collections a `client`
(B2B org contact) or `customer` (B2C) subject may read, and which whitelisted
create-actions they may perform. The contribution is a single dependency-free
class discovered by convention FQCN and duck-typed by portaliq — pipelinq is
inert without portaliq installed. The claim-names contract
(`claims.pipelinq.clientId` / `contactId` / `customerUid`), the
schema→scopeField→claim scoping map, and the internal-data exclusions
(contactmoment, booking, berichtenboxMessage) are specified in the change's
`design.md` and are STABLE once shipped.

## Requirements

### Requirement: Dependency-Free Provider Discovery

pipelinq MUST expose exactly one portal contribution class at the convention FQCN `OCA\Pipelinq\Portal\PortalContributionProvider`. The class MUST be plain and dependency-free: no portaliq imports, no `implements` clause, no info.xml dependency, no constructor dependencies — portaliq duck-types it via `method_exists()`, and without portaliq installed the class MUST be inert (pipelinq behaves exactly as before). It MUST implement both `getAudiences(): array` (contract v2) and `getAudience(): string` (contract v1 fallback returning the primary audience).

#### Scenario: Provider is discoverable and inert without portaliq
@e2e exclude covered by PortalContributionProviderTest::testProviderIsPlainAndDependencyFree (phpunit): the provider sits at the convention FQCN, implements and extends nothing, builds without arguments and names no portaliq symbol

- **WHEN** the class `OCA\Pipelinq\Portal\PortalContributionProvider` is constructed directly (no container, no portaliq)
- **THEN** construction MUST succeed without any portaliq class being loadable
- **AND** the class MUST declare no constructor parameters and reference no portaliq symbol

#### Scenario: Audiences advertised on both contract versions

- **WHEN** portaliq probes the provider
- **THEN** `getAudiences()` MUST return `['client', 'customer']`
- **AND** `getAudience()` MUST return `'client'` (the primary audience) for v1 registries
- `@e2e exclude` pure data contract with no UI in pipelinq; asserted by PHPUnit

### Requirement: Client Audience Contribution

For a subject with `audience = 'client'`, `getContribution()` MUST return a manifest whose collections expose exactly `request`, `complaint`, and `contract` from the `pipelinq` register — scoped by `client`, `client`, and `clientRef` respectively, all via `scopeClaim: "clientId"` (the pipelinq `client` object UUID) — and whose actions whitelist exactly two `create` actions: `request` with fields `title`, `description`, `category` and `complaint` with fields `title`, `description`, `category`. No action may expose `status`, assignment, pipeline/queue, or SLA fields.

#### Scenario: Client sees org-scoped read collections
@e2e exclude covered in part by tests/Unit/Portal/PortalContributionProviderTest.php::testClientCollectionsAreOrgScoped (phpunit: the client request, complaint and contract collections are scoped by `clientId` on register `pipelinq`, each narrowed to its own kind). The scenario's last line is out of date: the provider now also offers a field-projected `clientContactmoments` collection, which the test expects

- **GIVEN** a resolved subject with `audience = 'client'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest MUST contain collections for `request` (scopeField `client`), `complaint` (scopeField `client`) and `contract` (scopeField `clientRef`), each with `scopeClaim` `clientId`, register `pipelinq`, `listable: true`
- **AND** it MUST NOT contain a `contactmoment` collection (internal `notes` would leak — see the change design.md exclusions)

#### Scenario: Client create actions are conservative whitelists
@e2e exclude covered by PortalContributionProviderTest::testClientActionsAreConservativeWhitelists (phpunit): the client manifest's create actions carry the whitelisted fields, stamp the ticket kind server-side and expose none of the internal ones

- **GIVEN** a resolved subject with `audience = 'client'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest's `create` actions MUST include `create request` (fields `title`, `description`, `category`) and `create complaint` (fields `title`, `description`, `complaintCategory`), each stamping its `ticketType` from `defaults` and never accepting it as a field
- **AND** no action field list may include `status`, `assignee`, `assignedTo`, `priority`, `pipeline`, `queue`, `stage`, `slaDeadline`, `slaStatus`, `client`, `contact`, `resolution`, `resolvedAt`
#### Scenario: Client create actions are the named set
@e2e exclude covered by PortalContributionProviderTest::testClientActionsAreConservativeWhitelists (phpunit): the create actions are the six named, createRequest and createComplaint carry exactly their whitelisted fields and server-side ticketType default, and no action exposes a forbidden field.

- **GIVEN** a resolved subject with `audience = 'client'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the create actions MUST be exactly `askQuestion`, `createComplaint`, `createOwnComplaint`, `createOwnRequest`, `createRequest` and `replyToRequest`
- **AND** `createRequest` MUST take the fields `title`, `description`, `category` and `createComplaint` the fields `title`, `description`, `complaintCategory`, each stamping its `ticketType` server-side from `defaults` and keeping `scopeField` `client` with `scopeClaim` `clientId`
- **AND** no action field list may include `status`, `assignee`, `assignedTo`, `priority`, `pipeline`, `queue`, `stage`, `client`, `contact`, `resolution`, `resolvedAt` or any SLA property

### Requirement: Customer Audience Contribution

For a subject with `audience = 'customer'`, `getContribution()` MUST return a manifest whose collections expose exactly `avgVerzoek` (scopeField `verzoekerContact`, `scopeClaim: "contactId"`, `minTrust: "substantial"`) and `customerLoyaltyAccount` (scopeField `customerId`, `scopeClaim: "customerUid"`) from the `pipelinq` register, and whose actions whitelist exactly one `create` action: `avgVerzoek` (DSAR intake) with fields `artikel`, `specifiekeVraag`, `scope`. Lifecycle, handler, deadline and verification properties MUST stay server-side.

#### Scenario: Customer sees own DSAR and loyalty surfaces

- **GIVEN** a resolved subject with `audience = 'customer'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest MUST contain an `avgVerzoek` collection scoped by `verzoekerContact` via claim `contactId` with `minTrust` `substantial`
- **AND** a `customerLoyaltyAccount` collection scoped by `customerId` via claim `customerUid`
- **AND** it MUST NOT contain `booking` (staff-only `internalNotes` — see the change design.md) or any `berichtenboxMessage` inbox (BSN-scoped, not a contact/customer UUID ref)

#### Scenario: DSAR intake is the only customer action

- **GIVEN** a resolved subject with `audience = 'customer'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest actions MUST be exactly `create avgVerzoek` with fields `artikel`, `specifiekeVraag`, `scope`
- **AND** the field list MUST NOT include `status`, `behandelaar`, `verzoekerBsn`, `verzoekerBsnGeverifieerd`, `wettelijkeTermijnVerloopt`, or any retention/outcome property

### Requirement: Fail-Closed Contribution

`getContribution()` MUST return `null` for any subject whose `audience` is not one pipelinq serves (including a missing audience key), and MUST branch only on server-derived subject data (`subjectRef`, `audience`, `organisation`, `trust`) — never on client-supplied input. The manifest MUST NOT contain `endpoint` actions in Wave 1.

#### Scenario: Unknown audience yields null
@e2e exclude covered by PortalContributionProviderTest::testUnknownAudienceYieldsNull (phpunit): asserts getContribution returns null for audience supplier, an empty subject, no audience key and an empty audience.

- **WHEN** `getContribution()` is called with `audience` `'supplier'`, an empty subject, or no audience key
- **THEN** it MUST return `null` in every case

#### Scenario: No endpoint actions in Wave 1

- **WHEN** `getContribution()` is called for any served audience
- **THEN** every declared action MUST have `type = 'create'` (receiver-side assertion verification does not exist yet)

### Requirement: Field-Projected Client Contactmoment Collection

For a subject with `audience = 'client'`, `getContribution()` MUST return a manifest whose collections include `contactmoment` from the `pipelinq` register, scoped by `client` via `scopeClaim: "clientId"`, with a `fields` whitelist of exactly `subject`, `channel`, `outcome`, `contactedAt`. The whitelist MUST NOT include any staff-only or internal property — `summary`, `notes`, `channelMetadata`, `duration`, `agent`, `contactsUid`, the linking refs, or any CTI union field (recording URL, disposition notes, telephony numbers).

#### Scenario: Client contactmoment is field-projected to client-safe facts

- **GIVEN** a resolved subject with `audience = 'client'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest MUST contain a `contactmoment` collection (id `clientContactmoments`, scopeField `client`, `scopeClaim` `clientId`, register `pipelinq`, `listable: true`) with `fields` exactly `["subject", "channel", "outcome", "contactedAt"]`
- **AND** the `fields` whitelist MUST NOT contain `notes`, `channelMetadata`, `duration`, `agent`, `contactsUid`, `summary`, `recording_url`, or `disposition_notes`
- `@e2e exclude` projection is enforced portaliq-side after per-row verification; pipelinq ships only the declarative whitelist, pinned by PHPUnit — no pipelinq UI renders it

### Requirement: Field-Projected Customer Booking Collection

For a subject with `audience = 'customer'`, `getContribution()` MUST return a manifest whose collections include `booking` from the `pipelinq` register, scoped by `customerId` via `scopeClaim: "customerUid"` (the Nextcloud addressbook contact-UID identity space, NOT the pipelinq `contact` object UUID), gated at `minTrust: "substantial"`, with a `fields` whitelist of exactly `serviceId`, `startAt`, `endAt`, `status`, `notes`, `depositAmount`, `depositPaidAt`. The whitelist MUST NOT include `internalNotes`, `statusHistory`, `resourceAssignments`, cancellation-actor fields, or provenance/ops timestamps.

#### Scenario: Customer booking is field-projected and trust-gated
@e2e exclude covered by PortalContributionProviderTest::testCustomerBookingIsFieldProjected (phpunit): the customerBookings collection scopes on customerId and the customerUid claim, needs trust substantial, lists exactly the seven customer-facing fields and none of the staff-only ones; adding a staff field to the whitelist fails it.

- **GIVEN** a resolved subject with `audience = 'customer'`
- **WHEN** `getContribution($subject)` is called
- **THEN** the manifest MUST contain a `booking` collection (id `customerBookings`, scopeField `customerId`, `scopeClaim` `customerUid`, `minTrust` `substantial`, register `pipelinq`, `listable: true`) with `fields` exactly `["serviceId", "startAt", "endAt", "status", "notes", "depositAmount", "depositPaidAt"]`
- **AND** the `fields` whitelist MUST NOT contain `internalNotes`, `statusHistory`, `resourceAssignments`, `source`, `cancelledBy`, `cancellationReason`, or `previousBookingId`

### Requirement: Projection Whitelists Track The Shipped Register

Every field declared in a collection `fields` whitelist MUST exist as a property on the collection's schema in the shipped register config (`pipelinq_register.json` + `register.d/*.json`, union-merged), so a register drift (renamed or removed field) fails a pin test instead of silently dropping a projected column. `berichtenboxMessage` MUST remain excluded from all audiences (BSN-scoped, not a contact/customer UUID domain ref).

#### Scenario: Projected fields exist on the schema; Berichtenbox stays excluded

- **WHEN** the register-drift pin test loads the schema property universe at HEAD
- **THEN** every `fields` entry on every collection MUST resolve to a real property on that collection's schema
- **AND** no manifest for any audience may contain a `berichtenboxMessage` collection
- `@e2e exclude` register-drift is a static config invariant asserted by PHPUnit against the shipped JSON; no runtime UI

### Requirement: A portal assertion is verified with portaliq's dedicated secret only (REQ-PVS-001)

The app SHALL verify a portal assertion only with portaliq's dedicated `jwt_signing_secret`, read decrypted through `IAppConfig`. It SHALL NOT fall back to the Nextcloud instance `secret` or any other key. When portaliq's secret is empty or shorter than 16 characters, every assertion SHALL be refused.

#### Scenario: Portaliq's secret is missing
@e2e exclude covered by PortalAssertionVerifierTest::testNoFallbackToTheInstanceSecret (phpunit): with portaliq's secret empty or short, an assertion signed with the instance secret verifies to null.
- GIVEN portaliq has no dedicated signing secret
- WHEN a request arrives with an assertion signed with the Nextcloud instance secret
- THEN the app refuses it as if it carried no assertion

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

### Requirement: A client signs or declines their own quote in the portal

Pipelinq MUST contribute to the `client` audience the portal's signing contract on `myQuotes`: endpoint row actions `sign` (fields `quote`, `consent`), `decline` (fields `quote`, `reason`), both only on a quote whose status is `sent`, and `viewDocument` (field `quote`), each with `rowField: quote` and `scopeClaim: clientId`, so portaliq's sign dialog shows the quote's PDF and asks the one statement "Ik heb dit document gelezen en ik onderteken het." (board conduction/PtContractSign). The signed quote is the contract. The receivers (`POST /api/portal/quotes/sign`, `/decline`, `/document`) MUST take the subject and the client only from portaliq's verified assertion and MUST answer 404 for a quote whose `client` is not that client. `sign` MUST answer 409 for a quote that is not `sent` and 422 without the consent, and otherwise MUST store `signingStatus: signed`, `signedAt`, `signedBy` (the assertion's subject), `acceptedAt` and `acceptedStatements` and move the quote along its `accept` transition. `decline` MUST answer 409 for a quote that is not `sent` and 422 for a blank reason, and otherwise MUST store `signingStatus: declined`, `declinedAt` and `declineReason` and move the quote along its `reject` transition. `viewDocument` MUST answer the quote's PDF as `documentName`, `mimeType` and `contentBase64`, or 404 when the quote has none.

#### Scenario: Gemeente Zuiddrecht signs its hosting quote in Mijn Conduction
@e2e exclude covered by PortalQuoteSigningTest::testSigningStoresTheSignatureAndAcceptsTheQuote (phpunit): the sent quote is saved signed by the assertion's subject, then the accept transition runs.
- GIVEN the Zuiddrecht contact's portal account names its client and the hosting quote is sent
- WHEN they open Documenten, Contracten, read the quote in the sign dialog, tick "Ik heb dit document gelezen en ik onderteken het." and sign
- THEN the quote is accepted, signed by them at that moment, and becomes the contract

#### Scenario: The contact declines with a reason
@e2e exclude covered by PortalQuoteSigningTest::testDecliningKeepsTheReasonAndRejectsTheQuote (phpunit): the reason and moment are saved, then the reject transition runs.
- GIVEN a sent quote of the contact's client
- WHEN they choose "Weiger met deze reden" and give a reason
- THEN the quote is rejected with the moment and the reason

#### Scenario: Another client's quote cannot be signed, declined or read
@e2e exclude covered by PortalQuoteSigningTest::testAnotherClientsQuoteIsNotFoundAndNothingIsWritten (phpunit): a quote of another client answers not_found with no save and no transition.
- GIVEN a quote whose client is someone else
- WHEN its id is sent to a receiver under the contact's assertion
- THEN the answer is 404 and nothing is written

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

### Requirement: a client archives a message in the customer portal (REQ-CMP-008)
The `myMessages` collection SHALL name `portalArchived` as its archive field (`messageFields.archived`),
so the portal's archive endpoint writes that one boolean on the client's own portal interaction and
the portal's archived tab lists it (board conduction/PtMessages "Archiveer", "Gearchiveerd").
`portalArchived` SHALL be a ticket property hidden from forms, false by default.

#### Scenario: Fatima archives a conversation
- GIVEN Fatima reads "Kwartaalgesprek Q1 2027" in Mijn Conduction
- WHEN she chooses "Archiveer"
- THEN portaliq writes only `portalArchived: true` on that interaction, and it shows under Gearchiveerd
- @e2e exclude covered by PortalMessagesTest::testTheInboxReadsTheInteractionsPortalFieldsOnly (phpunit) and portaliq ContributionControllerTest archive tests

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

### Requirement: the client opts in to news in the portal (REQ-CMP-005)

The customer contribution MUST declare the rule key `pipelinq.news`, portaliq's news kind, so the
portal's notification settings offer a News choice next to the e-mail per new message; the choice is
off until the client switches it on (portaliq a-resident-opts-in-to-news, REQ-NAP-014). News from
the organisation MUST reach the client as a portal message with that rule key and the sending portal
organisation (`occ pipelinq:portal:news <subjectRef>... --organisation=<slug> --title=... [--text=...]`;
portaliq lists a message only in the inbox of the organisation it names); portaliq e-mails it only to a
client who opted in. There is no SMS choice and no appointment reminder a day before: no SMS
transport exists (Ruben, 5 Dec 2026: build only what sends; the board's SMS row is not built).

#### Scenario: Wilma switches news on

- GIVEN Wilma Brands signed in to Mijn Zuidwaard and opens Berichten' notification settings
- THEN she sees "Nieuws" unchecked beside "Nieuwe berichten", and no SMS row
- WHEN she checks "Nieuws" for e-mail and saves, and Zuidwaard sends news to her
- THEN the news is in her inbox and she gets an e-mail "Nieuws van Zuidwaard"

#### Scenario: a client who did not opt in

- GIVEN a client who never switched news on
- WHEN Zuidwaard sends news to them
- THEN the news is in their inbox and no e-mail is sent

### Requirement: An organisation reads its request's ticket number

The `clientRequests` collection SHALL project the ticket's `reference` and
SHALL show it as the first field of the ticket card, labelled "Nummer".

#### Scenario: A contact opens a ticket
@e2e exclude covered by PortalContributionProviderTest::testOnlyTheOrganisationsRequestsShowTheirPriority (phpunit): clientRequests projects reference, the detail card's first field is reference and its label is Nummer, so the card opens on 'Nummer T-2026-0871'

- **GIVEN** a request ticket of organisation `org-1` with reference `T-2026-0871`
- **WHEN** a contact of `org-1` opens the ticket in the portal
- **THEN** the card's first field reads "Nummer" with `T-2026-0871`

### Requirement: An organisation reads the priority of its own requests

The `clientRequests` collection SHALL project `priority` and SHALL show it as a
column and in the ticket card, labelled Laag, Normaal, Hoog or Urgent. No
other client or customer collection SHALL project `priority`, and no client
action SHALL accept it as a field.

#### Scenario: A contact opens the organisation's tickets
@e2e exclude covered by PortalContributionProviderTest::testOnlyTheOrganisationsRequestsShowTheirPriority (phpunit): clientRequests projects priority with value label high => Hoog and none of assignee, pipeline, stage, contact, notes.

- **GIVEN** a request ticket of organisation `org-1` with priority `high`
- **WHEN** a contact of `org-1` lists the organisation's tickets
- **THEN** the row carries priority `high`, shown as "Hoog"
- **AND** the row carries no `assignee`, `pipeline`, `stage`, `contact` or `notes`

#### Scenario: A complaint keeps its priority back
@e2e exclude covered by PortalContributionProviderTest::testOnlyTheOrganisationsRequestsShowTheirPriority (phpunit): every collection but clientRequests, clientComplaints included, projects no priority.

- **GIVEN** a complaint ticket of organisation `org-1` with priority `urgent`
- **WHEN** a contact of `org-1` lists the organisation's complaints
- **THEN** the row carries no `priority`

### Requirement: An organisation reads who follows its request

A ticket SHALL keep `followerNames`, the full names of its reporting `contact`
and of the contacts in `followers`, reporter first and each name once, updated
on every save. A contact SHALL count only when its `client` is the ticket's own
`client`; a ticket without a client SHALL name nobody. The `clientRequests`
collection SHALL project `followerNames` and show it in the ticket card with
the label "Volgers", and SHALL NOT project `followers` or `contact`.

#### Scenario: Two people of the organisation follow a ticket
@e2e exclude covered by TicketFollowerNamesListenerTest::testTheReporterAndTheFollowersAreNamed (phpunit): followerNames become Fatima el Idrissi then Bram Kok, each once.

- **GIVEN** a request ticket of organisation `org-1` reported by contact "Fatima el Idrissi" of `org-1`
- **WHEN** staff add contact "Bram Kok" of `org-1` to its followers
- **THEN** its `followerNames` are "Fatima el Idrissi", "Bram Kok"
- **AND** a contact of `org-1` who opens the ticket reads both names and no contact id

#### Scenario: A contact of another organisation is never named
@e2e exclude covered by TicketFollowerNamesListenerTest::testOnlyContactsOfTheTicketsOwnClientCount (phpunit): a follower of org-2 is left out of an org-1 ticket's followerNames.

- **GIVEN** a request ticket of organisation `org-1`
- **WHEN** a contact of `org-2` is added to its followers
- **THEN** its `followerNames` do not hold that contact's name

### Requirement: An organisation reads who reported its request

A ticket SHALL keep `reporterName`, the full name of its reporting `contact`,
updated on every save. It SHALL be empty without a client, and when the
contact's `client` is not the ticket's own `client`. A ticket without a
`contact` SHALL keep the `reporterName` it was given (a team or a submitter
not on file, as an example set or a web form writes it). Such a ticket SHALL
hold `reporterKind` "team"; a ticket with a reporting contact, or without any
reporter, SHALL hold none. The
`clientRequests` collection SHALL project `reporterName` and `reporterKind` and
show the name in the ticket card with the label "Gemeld door", and SHALL NOT
project `contact`.

#### Scenario: The ticket names who reported it
@e2e exclude covered by TicketFollowerNamesListenerTest::testTheReporterAndTheFollowersAreNamed (phpunit): saving the ticket stores reporterName Fatima el Idrissi.

- **GIVEN** a request ticket of organisation `org-1` reported by contact "Fatima el Idrissi" of `org-1`
- **WHEN** the ticket is saved
- **THEN** its `reporterName` is "Fatima el Idrissi"
- **AND** a contact of `org-1` who opens the ticket reads "Gemeld door" with that name and no contact id

#### Scenario: A reporter of another organisation is never named
@e2e exclude covered by TicketFollowerNamesListenerTest::testAReporterOfAnotherClientIsNotNamed (phpunit): a reporting contact of another client writes no reporterName.

- **GIVEN** a request ticket of organisation `org-1` whose `contact` belongs to `org-2`
- **WHEN** the ticket is saved
- **THEN** its `reporterName` is empty

#### Scenario: A reporter not on file is kept

- **GIVEN** a request ticket of organisation `org-1` without a `contact`, created with `reporterName` "Team Communicatie"
- **WHEN** the ticket is saved, and saved again later
- **THEN** its `reporterName` is still "Team Communicatie"
- **AND** its `reporterKind` is "team"

#### Scenario: A reporting contact clears the team kind
@e2e exclude covered by TicketFollowerNamesListenerTest::testAReportingContactClearsTheTeamKind (phpunit): adding contact Bram Kok writes reporterName Bram Kok and an empty reporterKind.

- **GIVEN** a request ticket of organisation `org-1` with `reporterName` "Team Communicatie" and `reporterKind` "team"
- **WHEN** contact "Bram Kok" of `org-1` is set as its reporting contact and it is saved
- **THEN** its `reporterName` is "Bram Kok" and its `reporterKind` is empty

### Requirement: An organisation reads who handles its request, by first name

A ticket SHALL keep `handlerName`, the first word of its assignee's display
name, updated on every save. It SHALL be empty without an assignee, for an
assignee that is not a Nextcloud user, and when the display name equals the
user id. The `clientRequests` collection SHALL project `handlerName` and show
it in the ticket card and as the tickets table's `Behandelaar` column with
render `user` (the portal draws the initials beside the name, board
conduction/PtTickets), and SHALL NOT project `assignee`.

#### Scenario: A handler picks up the ticket
@e2e exclude covered by TicketHandlerNameListenerTest::testAnAssignedTicketKeepsTheFirstName (phpunit): assigning noor (Noor de Vries) stores handlerName Noor.

- **GIVEN** a request ticket of organisation `org-1` without an assignee
- **WHEN** it is assigned to user `noor` with display name "Noor de Vries"
- **THEN** its `handlerName` is "Noor"
- **AND** a contact of `org-1` who opens the ticket reads "Noor" and never `noor`

#### Scenario: A display name that is only the user id
@e2e exclude covered by TicketHandlerNameListenerTest::testNoNameWithoutAPersonsName (phpunit): assignee bram whose display name is bram stores an empty handlerName.

- **GIVEN** user `bram` whose display name is `bram`
- **WHEN** a ticket is assigned to `bram`
- **THEN** its `handlerName` is empty

### Requirement: The organisation's tickets table leads with what is open and what waits

The `clientRequests` collection SHALL declare a `lead` of two sentences (portaliq
`lead` list, board conduction/PtTickets): "{count} open." (or "1 open.") over the
tickets in `new`, `open`, `in_progress` or `awaiting_customer`, and "1 wacht op je
antwoord." / "{count} wachten op je antwoord." over those in `awaiting_customer`.
A third sentence covers the open tickets whose `agreement.state` is `breached`:
"Alles binnen de afgesproken tijd." when there are tickets and none has, else
"1 ticket buiten de afgesproken tijd." / "{count} tickets buiten de afgesproken
tijd.". A sentence without a ticket to count is left out by the portal.

#### Scenario: Three open, one waits
@e2e exclude covered by PortalContributionProviderTest::testOnlyTheOrganisationsRequestsShowTheirPriority (phpunit): clientRequests declares the lead sentences '{count} open.', the waiting sentence over awaiting_customer and 'Alles binnen de afgesproken tijd.' keyed on agreement.state, which the portal draws above the tickets table

- **GIVEN** organisation `org-1` with tickets in `new`, `in_progress` and `awaiting_customer`, and one `resolved`
- **WHEN** a contact of `org-1` opens Tickets
- **THEN** above the table they read "3 open. 1 wacht op je antwoord. Alles binnen de afgesproken tijd." while no open ticket breached its term

### Requirement: A ticket records when it was resolved

A ticket SHALL record the moment its status becomes `completed` or `resolved`
in `resolvedAt`, on that save, without who resolved it, and SHALL keep a
moment already stored. The `clientRequests` collection SHALL project
`resolvedAt`, so a portal can measure the agreed resolution times (board
conduction/PtTickets "Je afspraken": "Oplossing P1 < 8 uur").

#### Scenario: A handler completes a request
@e2e exclude covered by TicketResolvedAtListenerTest::testACompletedTicketRecordsTheMoment (phpunit): in_progress to completed writes resolvedAt with the moment of the save.

- **GIVEN** a request ticket stored with status `in_progress` and no `resolvedAt`
- **WHEN** a handler sets its status to `completed`
- **THEN** its `resolvedAt` holds the moment of that save

#### Scenario: A resolved ticket is saved again
@e2e exclude covered by TicketResolvedAtListenerTest::testAStoredMomentIsKept (phpunit): a later save of a completed ticket leaves resolvedAt as it was.

- **GIVEN** a completed request ticket with `resolvedAt` 2026-12-14T09:00:00+00:00
- **WHEN** the ticket is saved with another title
- **THEN** its `resolvedAt` is still 2026-12-14T09:00:00+00:00

### Requirement: A client reads the status timeline of one organisation ticket

A ticket SHALL record each status it takes, with the moment and without who
changed it, in `statusChanges`, on every save that changes the status. The
`clientRequests` collection SHALL declare a `timeline` provider that returns
the opened request's `statusChanges` as timeline entries, and SHALL NOT
project `statusChanges`, `assignee` or `notes` (`priority` is projected on purpose: change client-request-priority).
A ticket SHALL also record each handler it is given, by display name with the
moment and never the user id, in `assignments`; the timeline SHALL merge those
as "Toegewezen aan <name>", oldest first (board conduction/PtTicket).

#### Scenario: A handler picks up an organisation's ticket
@e2e exclude covered by TicketStatusChangesListenerTest::testAChangedStatusAppendsOnce (phpunit): new to in_progress leaves statusChanges holding both statuses with a moment and no actor.

- **GIVEN** a request ticket of organisation `org-1` stored with status `new`
- **WHEN** a handler sets its status to `in_progress`
- **THEN** its `statusChanges` hold `new` and `in_progress`, each with its moment and no actor
- **AND** a contact of `org-1` who opens the ticket reads "Ontvangen" and "In behandeling" in its timeline

#### Scenario: A save that keeps the status
@e2e exclude covered by TicketStatusChangesListenerTest::testNothingIsAddedWhenTheStatusDidNotChange (phpunit): a save with another title and the same status adds no entry.

- **GIVEN** a request ticket with status `in_progress` as its last recorded status
- **WHEN** the ticket is saved with another title
- **THEN** no entry is added to `statusChanges`

#### Scenario: A handler is given an organisation's ticket
@e2e exclude covered by TicketAssignmentsListenerTest::testANewTicketRecordsItsHandler and RequestConversationTest::testTheTimelineNamesEachHandlerBetweenTheStatuses (phpunit): assignee jules (display name Jules Bakker) stores {name: Jules Bakker, at} without the uid; the timeline reads Ontvangen, Toegewezen aan Jules Bakker, In behandeling in moment order.

- **GIVEN** a request ticket of organisation `org-1` received at 11:20
- **WHEN** it is assigned to `jules` (display name "Jules Bakker") at 11:34 and set to `in_progress` at 12:05
- **THEN** its `assignments` hold "Jules Bakker" with the moment and not the user id
- **AND** a contact of `org-1` reads "Ontvangen", "Toegewezen aan Jules Bakker" and "In behandeling" in that order in its timeline

### Requirement: A client reads and answers the conversation on one organisation ticket

The `clientRequests` collection SHALL declare a `messages` provider that
returns the opened request's portal interactions from the request's own
`client` only. A `replyToRequest` create action SHALL preset `parentTicket` to
the opened request, stamp kind, channel and direction server-side and stamp
`client` from the `clientId` claim. `organisationRequests` SHALL end with a
`messages` block that asks with `replyToRequest`.

#### Scenario: A client answers their organisation's ticket
@e2e exclude covered by PortalContributionProviderTest::testAnOrganisationTicketCarriesItsConversation and RequestConversationTest::testTheConversationReadsBothWays (phpunit): the reply action creates an inbound portal interaction with parentTicket the request, scoped on client from the clientId claim; the conversation of req-1 lists the client's 'Het werkt nog niet.' and the handler's 'We kijken ernaar.' in order

- **GIVEN** a request ticket of organisation `org-1` with a message from the handler
- **WHEN** a contact of `org-1` opens the ticket and sends "Het werkt nog niet."
- **THEN** an interaction with `parentTicket` the request and `client` `org-1` is stored
- **AND** the conversation lists the handler's message and the reply

#### Scenario: A reply aimed at another organisation's ticket
@e2e exclude covered by RequestConversationTest::testAnotherClientsReplyIsLeftOut (phpunit): a reply of org-2 naming org-1's request as parentTicket is not in its messages.

- **GIVEN** a contact of `org-2` files a reply naming `org-1`'s request as `parentTicket`
- **WHEN** a contact of `org-1` opens that request
- **THEN** the reply of `org-2` is not in its conversation

#### Scenario: The conversation names who wrote
@e2e exclude covered by RequestConversationTest::testTheConversationNamesTheReporterOrganisationAndTheHandler (phpunit): the opening carries reporterOrganisation, an answer the handler's first name.

- **GIVEN** request T-2026-0871 of `org-1` reported by Fatima el Idrissi of Gemeente Zuiddrecht and handled by Jules, with an answer and no `portalSender`
- **WHEN** a contact of `org-1` opens that request
- **THEN** the opening message carries `senderName` "Fatima el Idrissi" and `senderOrganisation` "Gemeente Zuiddrecht"
- **AND** the answer carries `senderName` "Jules" (the handler's first name, never a user id); a `portalSender` the handler chose wins over it

#### Scenario: A post names the files it came with
@e2e exclude covered by RequestConversationTest::testAPostNamesTheFilesItCameWith (phpunit): the opening post of req-1 names schermafbeelding-indexeren.png and log.zip, a reply names indexer.log, and a reply that lists a file of the request names nothing.

- **GIVEN** request T-2026-0871 of `org-1` opened with the file "schermafbeelding-indexeren.png" and a reply that came with "indexer.log"
- **WHEN** a contact of `org-1` opens that request
- **THEN** the opening message carries `files` ["schermafbeelding-indexeren.png"] and the reply carries `files` ["indexer.log"]
- **AND** a post names only files stored on its own ticket, and never a file id or path

### Requirement: An organisation reads how far the agreed term of its request has run

A ticket SHALL keep `agreement`, a summary of the SLA target that answers the
customer (resolution first, then first response, then acknowledgement, else the
first target with a due date): `kind`, `duration`, `progress` (whole percent,
0 to 100), `paused` and `state`, updated on every save. When the ticket has an
`slaDeadline` the summary SHALL also hold `dueAt`, that moment, so the portal
can say when the answer is due; it holds no actor. It SHALL be empty
without an SLA policy or a dated target. The `clientRequests` collection SHALL
project `agreement` and SHALL NOT project `slaStatus`.

#### Scenario: The ticket waits on the customer
@e2e exclude covered by TicketAgreementListenerTest::testAPausedTicketKeepsTheResolutionSummary (phpunit): a paused ticket stores agreement {resolution, P2D, 55, paused true, on-track} without the policy id or breach ids.

- **GIVEN** a request ticket of organisation `org-1` under a policy with a resolution target of `P2D`, 55% consumed
- **WHEN** it is paused because it waits on the customer and is saved
- **THEN** its `agreement` is {kind resolution, duration P2D, progress 55, paused true, state on-track}
- **AND** a contact of `org-1` reads that summary and never the policy id or breach events

#### Scenario: The answer is due today
@e2e exclude covered by TicketAgreementListenerTest::testTheSummaryNamesWhenTheAnswerIsDue (phpunit): a ticket with an slaDeadline stores it as agreement.dueAt, trimmed, and a ticket without one has no dueAt.

- **GIVEN** a request ticket under a policy whose `slaDeadline` is today at 17:00
- **WHEN** it is saved
- **THEN** its `agreement` holds `dueAt` with today at 17:00
- **AND** a ticket without an `slaDeadline` has no `dueAt` in its `agreement`

#### Scenario: No policy applies
@e2e exclude covered by TicketAgreementListenerTest::testLosingThePolicyClearsTheSummary (phpunit): a ticket without an SLA envelope is saved with an empty agreement.

- **GIVEN** a request ticket without an SLA policy
- **WHEN** it is saved
- **THEN** its `agreement` is empty

### Requirement: An organisation marks its own request as resolved

The client manifest SHALL declare an action `resolveRequest` on rows of
`clientRequests` whose status is `in_progress` or `awaiting_customer`. Its
endpoint SHALL resolve the request through the ticket lifecycle only when the
request is a `request` ticket of the caller's `clientId` and is in one of those
statuses. It SHALL answer 404 for a request of another organisation, or one
that does not exist, and 409 for a request in any other status, and SHALL
write no ticket field the client sends.

#### Scenario: A contact resolves a ticket that is being handled
@e2e exclude covered by PortalTicketResolutionTest::testARequestInProgressResolves (phpunit): an in_progress request of the caller runs the resolve transition and reads resolved.

- **GIVEN** a request ticket of organisation `org-1` with status `in_progress`
- **WHEN** a contact of `org-1` presses "Zet op opgelost"
- **THEN** the ticket moves through the `resolve` transition to `resolved`

#### Scenario: A ticket waiting for the customer
@e2e exclude covered by PortalTicketResolutionTest::testARequestWaitingForTheCustomerResumesFirst (phpunit): an awaiting_customer request runs resume, then resolve.

- **GIVEN** a request ticket of organisation `org-1` with status `awaiting_customer`
- **WHEN** a contact of `org-1` resolves it
- **THEN** the ticket moves through `resume` and then `resolve`

#### Scenario: Another organisation's ticket
@e2e exclude covered by PortalTicketResolveControllerTest::testAnotherOrganisationsTicketIsNotFound (phpunit): resolving an org-2 request as org-1 answers 404 and no transition runs.

- **GIVEN** a request ticket of organisation `org-2`
- **WHEN** a contact of `org-1` resolves it
- **THEN** the answer is 404 and no transition runs

### Requirement: An organisation approves a request that waits for it

The client manifest SHALL declare an action `approveRequest` on rows of
`clientRequests` whose status is `awaiting_customer`. Its endpoint SHALL,
only when the request is a `request` ticket of the caller's `clientId` in that
status, file the approval in the ticket's conversation as an inbound portal
interaction of the same client whose `parentTicket` is the request, and move
the request through the `resume` transition back to `in_progress`. It SHALL
answer 404 for a request of another organisation, or one that does not exist,
and 409 for a request in any other status, and SHALL write no ticket field the
client sends.

#### Scenario: A contact approves a ticket that waits for them
@e2e exclude covered by PortalTicketApprovalTest::testARequestWaitingForTheCustomerIsApproved (phpunit): an awaiting_customer request of the caller gets an inbound portal message "Akkoord gegeven." under it and runs resume.

- **GIVEN** a request ticket of organisation `org-1` with status `awaiting_customer`
- **WHEN** a contact of `org-1` presses "Akkoord geven"
- **THEN** an inbound portal interaction "Akkoord gegeven." is filed under the ticket
- **AND** the ticket moves through the `resume` transition to `in_progress`

#### Scenario: A ticket that does not wait for the customer
@e2e exclude covered by PortalTicketApproveControllerTest::testARequestInProgressIsAConflict (phpunit): approving an in_progress request answers 409 and nothing is written.

- **GIVEN** a request ticket of organisation `org-1` with status `in_progress`
- **WHEN** a contact of `org-1` approves it
- **THEN** the answer is 409, no message is filed and no transition runs

#### Scenario: Another organisation's ticket is not approved
@e2e exclude covered by PortalTicketApproveControllerTest::testAnotherOrganisationsTicketIsNotFound (phpunit): approving an org-2 request as org-1 answers 404 and nothing is written.

- **GIVEN** a request ticket of organisation `org-2` with status `awaiting_customer`
- **WHEN** a contact of `org-1` approves it
- **THEN** the answer is 404, no message is filed and no transition runs

### Requirement: An organisation answers its own request with files

The client manifest SHALL declare an endpoint action `answerRequest` on rows of
`clientRequests` whose status is `new`, `in_progress` or `awaiting_customer`,
with the hidden field `request`, the answer `description` and up to five files
under `files` (board commonground/PtTickets "Bestand toevoegen"). Its endpoint
SHALL, only when the request is a `request` ticket of the caller's `clientId`,
file the answer as an inbound portal interaction of the same client whose
`parentTicket` is the request itself, with the files stored on it. It SHALL
answer 404 for a request of another organisation, a ticket that is not a
request, or one that does not exist, 422 for an empty answer or more than five
files, and SHALL take the client from the portal assertion, never from the body.
The create action `replyToRequest` stays for the answer without files.

#### Scenario: A contact answers a ticket with a file
@e2e exclude covered by PortalMessageReplyTest::testAnOrganisationAnswersItsRequestWithAFile (phpunit): the answer is an inbound portal interaction under the request with the file's id on it.

- **GIVEN** a request ticket of organisation `org-1`
- **WHEN** a contact of `org-1` sends an answer with a screenshot
- **THEN** an inbound portal interaction with that answer is filed under the request
- **AND** the screenshot is stored on that interaction

#### Scenario: Another organisation's ticket takes no answer
@e2e exclude covered by PortalMessageReplyTest::testAnAnswerOnSomeoneElsesRequestIsNotFound (phpunit) and EndpointMessageControllerTest::testARequestAnswerOnSomeoneElsesRequestIsNotFound (phpunit): 404 and nothing is written.

- **GIVEN** a request ticket of organisation `org-2`
- **WHEN** a contact of `org-1` answers it
- **THEN** the answer is 404 and nothing is filed

#### Scenario: An empty answer or too many files
@e2e exclude covered by PortalMessageReplyTest::testAnEmptyAnswerOrTooManyFilesIsRefused (phpunit): 422 before anything is written.

- **GIVEN** a request ticket of organisation `org-1`
- **WHEN** a contact of `org-1` sends an empty answer, or six files
- **THEN** the answer is refused and nothing is filed

### Requirement: A ticket keeps the customer's rating of it

A ticket SHALL keep `satisfaction`, the `averageRating` (1 to 5) of the latest
survey response whose `linkedEntityId` is the ticket. It SHALL copy no answers,
NPS score, verbatim or contact. The `clientRequests` collection SHALL project it.

#### Scenario: The customer rates a resolved ticket
@e2e exclude covered by TicketSatisfactionListenerTest::testTheDeferredWorkWritesTheRatingOnTheTicket (phpunit): the queued rating is saved on the ticket as satisfaction 4.8.

- **GIVEN** resolved ticket `t-1` without `satisfaction`
- **WHEN** a survey response with `linkedEntityId` `t-1` and `averageRating` 4.8 is created
- **THEN** `t-1`'s `satisfaction` is 4.8

#### Scenario: A response without a rating changes nothing
@e2e exclude covered by TicketSatisfactionListenerTest::testAResponseWithoutARatingOrRecordOrOutOfScaleIsLeftAlone (phpunit): a response with only a verbatim answer queues no write to the ticket.

- **GIVEN** ticket `t-1` with `satisfaction` 4
- **WHEN** a survey response about `t-1` with only a verbatim answer is created
- **THEN** `t-1`'s `satisfaction` stays 4

### Requirement: A ticket keeps what it belongs to without uuids

A ticket SHALL keep `relations`, at most two entries `{kind, title, detail}`
updated on every save: kind `environment` from the stackiq environment in
`environment` (title the app and its version, detail the host), only an
environment of the ticket's own `client`. `relations` SHALL hold no uuid.

#### Scenario: A ticket about an app in the client's environment
@e2e exclude covered by TicketRelationsListenerTest::testTheAppInTheClientsEnvironmentIsNamed (phpunit): relations hold environment, OpenCatalogi 2.4.0, zuiddrecht.conduction.cloud.

- **GIVEN** a request ticket of organisation `org-1` in category "OpenCatalogi"
- **AND** its environment is `org-1`'s environment on host "zuiddrecht.conduction.cloud" with OpenCatalogi 2.4.0 installed
- **WHEN** the ticket is saved
- **THEN** its `relations` hold kind `environment`, title "OpenCatalogi 2.4.0", detail "zuiddrecht.conduction.cloud"

#### Scenario: An environment of another organisation is never named
@e2e exclude covered by TicketRelationsListenerTest::testOnlyTheTicketsOwnClientsEnvironmentCounts (phpunit): an org-2 environment on an org-1 ticket leaves relations empty.

- **GIVEN** a request ticket of organisation `org-1`
- **WHEN** its environment is set to an environment of `org-2`
- **THEN** its `relations` hold no entry of kind `environment`

#### Scenario: The ticket card names the app with its version
@e2e exclude covered by TicketRelationsListenerTest::testTheAppInTheClientsEnvironmentIsNamed and testTheAppNameFallsBackToTheCategory (phpunit): appName OpenCatalogi 2.4.0, else the category's words.

- **GIVEN** a request ticket of organisation `org-1` in category "OpenCatalogi" whose environment has OpenCatalogi 2.4.0 installed
- **WHEN** the ticket is saved
- **THEN** its `appName` reads "OpenCatalogi 2.4.0", and a portal shows it as "App" in place of the category (board conduction/PtTicket)
- **AND** a ticket whose environment does not report its app reads the category in the organisation's words ("KeepIQ", "Werkplek"); a ticket without a category has no `appName`

### Requirement: A ticket names the customer contract that governs it

Kind `agreement` SHALL come from the shillinq contract in `contract` (title
the contract's title, detail its number), only on a ticket with a client and
only for a customer contract (`direction` outbound) that is neither a draft
nor terminated, and only when the contract's counterparty is the ticket's own
client: its `counterpartyReference` is the client's `contactsUid` or an
address book URI ending in it.

#### Scenario: The ticket's agreement
@e2e exclude covered by TicketRelationsListenerTest::testTheCustomerContractIsTheAgreement (phpunit): relations hold agreement, SLA Plus 2026, C-2026-007.

- **GIVEN** a request ticket of organisation `org-1` governed by the active customer contract "SLA Plus 2026", number C-2026-007
- **WHEN** the ticket is saved
- **THEN** its `relations` hold kind `agreement`, title "SLA Plus 2026", detail "C-2026-007"

#### Scenario: A supplier's contract is never named
@e2e exclude covered by TicketRelationsListenerTest::testOnlyALiveCustomerContractCounts (phpunit): an inbound contract writes no agreement relation.

- **GIVEN** a request ticket whose `contract` is an inbound contract
- **WHEN** the ticket is saved
- **THEN** its `relations` hold no entry of kind `agreement`

#### Scenario: Another organisation's contract is never named
@e2e exclude covered by TicketRelationsListenerTest::testOnlyALiveCustomerContractCounts (phpunit): a customer contract whose counterparty is another client's contact writes no agreement relation.

- **GIVEN** a request ticket of organisation `org-1`
- **WHEN** its `contract` is a customer contract whose counterparty is `org-2`'s address book contact
- **THEN** its `relations` hold no entry of kind `agreement`

### Requirement: An organisation reads what its request belongs to

The `clientRequests` collection SHALL project `relations` with the label
"Hoort bij", and SHALL NOT project `environment` or `contract`.

#### Scenario: The client opens the ticket
@e2e exclude covered by TicketRelationsListenerTest::testTheAppInTheClientsEnvironmentIsNamed and PortalContributionGoldenTest::testGolden (phpunit): a request of org-1 in env-zd gets relations [{kind environment, title 'OpenCatalogi 2.4.0', detail the host}] with no uuid, and clientRequests shows relations under the label 'Hoort bij' as links

- **GIVEN** a request ticket of `org-1` with relations
- **WHEN** a contact of `org-1` opens it in the portal
- **THEN** they read the relations under "Hoort bij" and no uuid

### Requirement: An organisation reads its team at the supplier

The `clientOrganisation` collection SHALL project `portalTeam`, the client-safe list of people
the client's portal shows (board conduction/PtHome "Je team bij Conduction"): each entry a
`name`, a `role` as the client reads it and one action (`actionLabel`, `actionHref`). Beside
`name`, `address` and `email` it SHALL project `website`, the client's own domain (board
conduction/PtTeam "Organisatie" card). It SHALL NOT project `accountOwner` or any other
back-office field.

#### Scenario: A contact opens the overview
@e2e exclude covered by PortalContributionProviderTest::testClientOrganisationCarriesThePortalTeam (phpunit): the client audience's clientOrganisation collection projects exactly name, address, email, website and portalTeam (the team entries with name, role and action), and never accountOwner, lifecycleStage, segment, notes or churnRisk.

- **GIVEN** client `org-1` whose `portalTeam` names Noor de Vries (Je consultant, "Plan een gesprek")
- **WHEN** a contact of `org-1` reads the `clientOrganisation` collection
- **THEN** they read the team entry with its name, role and action
- **AND** they do not read the client's `accountOwner`

### Requirement: An organisation reads the kind of its request

The `clientRequests` collection SHALL project `requestType`, the kind of request the client
filed (bug, storing, vraag or aanvraag), so a portal can tab its outages apart (board
commonground/PtTickets "Storingen en onderhoud").

#### Scenario: The client lists its tickets
@e2e exclude covered by PortalContributionGoldenTest::testGolden (phpunit): the client audience's clientRequests collection projects requestType beside category and status.

- **GIVEN** a request ticket of `org-1` with `requestType` "storing"
- **WHEN** a contact of `org-1` lists the organisation's tickets in the portal
- **THEN** the row carries `requestType` "storing"

### Requirement: A client opens the papers of its contract on the portal

The `clientContracts` collection SHALL declare a `documents` provider `contractDocuments` that lists only the files on the opened contract that were released (shared) in OpenRegister, oldest first, each as `{id, title, kind, group, date, file, mimeType, size}`. `group` SHALL be the folder the paper belongs in by the words of its file name: `SLA`, `Privacy`, `Rapportages`, otherwise `Contracten`. A failed read SHALL list nothing. The organisation's `contracts` page SHALL end with a documents block over `clientContracts` with `eachRecord`, `together` and `groupBy: group`.

#### Scenario: The released papers of a contract are listed by folder
@e2e exclude covered by ContractDocumentsTest::testTheReleasedFilesReadAsEntriesOldestFirst (phpunit): only shared files of con-1 are asked; the signed contract, the SLA and the processing agreement read oldest first under Contracten, SLA and Privacy.

- **GIVEN** a contract of organisation `org-1` with a released signed contract, SLA and processing agreement
- **WHEN** a contact of `org-1` opens the Contracten page
- **THEN** the three papers are listed oldest first under Contracten, SLA and Privacy

#### Scenario: A paper's folder follows its name
@e2e exclude covered by ContractDocumentsTest::testAPapersFolderFollowsItsTitle (phpunit): service-level-agreement reads SLA, DPA_signed Privacy, Maandrapportage Rapportages, Islands offerte Contracten.

- **GIVEN** a released paper named "DPA_signed.pdf"
- **WHEN** the contract's papers are listed
- **THEN** the paper is in the Privacy folder

#### Scenario: A failed read lists nothing
@e2e exclude covered by ContractDocumentsTest::testAFailureAnswersNothing (phpunit): a throwing file service, a non-file node, no OpenRegister and an empty id all answer an empty list.

- **GIVEN** OpenRegister cannot read the contract's folder
- **WHEN** the contract's papers are listed
- **THEN** no paper is listed

#### Scenario: The contracts page lists every contract's papers
@e2e exclude covered by ContractDocumentsTest::testTheContractsPageListsThePapersOfEveryContract (phpunit): clientContracts declares the contractDocuments provider and the contracts page ends with the documents block (eachRecord, together, groupBy group).

- **GIVEN** the client audience's contribution
- **WHEN** portaliq reads its collections and pages
- **THEN** `clientContracts` declares the `contractDocuments` provider
- **AND** the `contracts` page lists the papers of every contract in one card, headed by folder

### Requirement: A ticket records when the organisation first answered it

A ticket SHALL keep `firstResponseAt`, the creation moment of the first
outbound portal interaction whose `parentTicket` is the ticket. It SHALL be
written once and SHALL NOT change on later replies. An inbound interaction (the
customer's own message) SHALL NOT set it. It SHALL hold no actor and no message.

#### Scenario: The organisation answers a ticket for the first time
@e2e exclude covered by TicketFirstResponseListenerTest::testAnOutboundPortalReplyQueuesItsTicketWithTheReplyMoment and TicketFirstResponseListenerTest::testTheDeferredWorkWritesTheMomentOnATicketWithoutOne (phpunit): an outbound portal reply on t-1 created 2026-12-02T11:30 queues t-1 with that moment, and the deferred work writes firstResponseAt 2026-12-02T11:30:00+00:00 on the ticket, keeping its other fields

- **GIVEN** request ticket `t-1` without `firstResponseAt`, opened on 2 December 09:00
- **WHEN** a handler's portal reply with `parentTicket` `t-1` is created on 2 December 11:30
- **THEN** `t-1`'s `firstResponseAt` is 2 December 11:30

#### Scenario: A second reply does not move the moment
@e2e exclude covered by TicketFirstResponseListenerTest::testALaterReplyNeverMovesTheMoment (phpunit): with firstResponseAt 2026-12-02T11:30 stored, a reply of 3 December saves nothing

- **GIVEN** request ticket `t-1` with `firstResponseAt` 2 December 11:30
- **WHEN** another outbound reply on `t-1` is created on 3 December
- **THEN** `t-1`'s `firstResponseAt` stays 2 December 11:30

#### Scenario: The customer's own message is no answer
@e2e exclude covered by TicketFirstResponseListenerTest::testTheCustomersOwnMessageIsNoAnswer (phpunit): an inbound portal interaction on t-1 queues no first-response work

- **GIVEN** request ticket `t-1` without `firstResponseAt`
- **WHEN** an inbound portal interaction with `parentTicket` `t-1` is created
- **THEN** `t-1` keeps no `firstResponseAt`

### Requirement: The first answer meets the SLA first-response target

When a ticket holds `firstResponseAt`, every SLA re-evaluation of the ticket SHALL mark its `firstResponse` target met at that moment (`status` met, `withAt` the moment), unless the target was already breached at that moment. The target SHALL be judged at the answer's own moment, in the target's calendar, so an answer in time counts as met however late the evaluation runs, and a late answer stays breached. No other target SHALL be marked by the answer. A ticket without a readable `firstResponseAt` SHALL leave the target open.

#### Scenario: An answer in time meets the target
@e2e exclude covered by SlaObjectUpdatedListenerTest::testTheFirstAnswerMeetsTheFirstResponseTargetOnlyInTime (phpunit): a PT4H 24x7 target started 08:00 and answered 09:40 reads met with withAt 09:40, evaluated weeks later; the resolution target is not met.

- **GIVEN** a request ticket whose first-response target of 4 hours started at 08:00
- **WHEN** the organisation first answers at 09:40 and the ticket is re-evaluated later
- **THEN** the first-response target is met at 09:40

#### Scenario: A late answer stays breached
@e2e exclude covered by SlaObjectUpdatedListenerTest::testTheFirstAnswerMeetsTheFirstResponseTargetOnlyInTime (phpunit): the same target answered at 13:00 reads breached.

- **GIVEN** the same ticket answered first at 13:00
- **WHEN** the ticket is re-evaluated
- **THEN** the first-response target is breached, not met

#### Scenario: No answer leaves the target open
@e2e exclude covered by SlaObjectUpdatedListenerTest::testNoFirstAnswerLeavesTheTargetOpen (phpunit): no, an empty and an unreadable firstResponseAt leave the target not met and without withAt.

- **GIVEN** a ticket without a first answer
- **WHEN** the ticket is re-evaluated
- **THEN** the first-response target is not met

### Requirement: The conversation names the handler in full

A request's conversation SHALL name the sender of the handler's answers by the full display name of the latest entry in the ticket's `assignments`, when the first word of that name equals the ticket's `handlerName`. Without assignments, or when the latest assignment is not the current handler, it SHALL name `handlerName`. A `portalSender` set on the ticket SHALL win over both. A user id SHALL never be a sender.

#### Scenario: The handler's answer carries the full name
@e2e exclude covered by RequestConversationTest::testTheConversationNamesTheHandlerInFull (phpunit)
- **GIVEN** a request with `handlerName` "Jules" whose latest assignment is "Jules Bakker"
- **WHEN** the organisation reads the conversation
- **THEN** the handler's answer is sent by "Jules Bakker"

#### Scenario: An assignment of someone else is not used
@e2e exclude covered by RequestConversationTest::testTheConversationNamesTheHandlerInFull (phpunit)
- **GIVEN** a request with `handlerName` "Jules" whose latest assignment is "Noor de Vries"
- **WHEN** the organisation reads the conversation
- **THEN** the handler's answer is sent by "Jules"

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

### Requirement: A client request names its type and the fields of that type

The client `createRequest` action SHALL let a client name the request type: `bug`, `storing`, `vraag` or `aanvraag` (App of omgeving aanvragen). It SHALL offer, besides the environment, the fields of those types: the affected app for a bug or an outage, the topic for a question and the app to install for an application. Every choice list of those fields SHALL end with Anders and N.v.t. The ticket SHALL store them as `requestType`, `affectedApp`, `topic` and `appToInstall`.

#### Scenario: The request form offers the four types
@e2e exclude covered by PortalRequestTypesTest::testTheRequestActionOffersTheFourTypes (phpunit): the client createRequest action whitelists requestType and offers bug, storing, vraag and aanvraag

- **GIVEN** a client signed in to the customer portal
- **WHEN** the portal reads pipelinq's client manifest
- **THEN** the `createRequest` action whitelists `requestType` with the options Bug, Storing, Vraag and App of omgeving aanvragen

#### Scenario: Every per-type choice list ends with Anders and N.v.t.
@e2e exclude covered by PortalRequestTypesTest::testEveryChoiceListEndsWithAndersAndNvt (phpunit): affectedApp, topic and appToInstall end with anders and nvt

- **GIVEN** the client `createRequest` action
- **WHEN** the portal reads the options of `affectedApp`, `topic` and `appToInstall`
- **THEN** each list ends with Anders and N.v.t.

#### Scenario: A type's own fields show only for that type
@e2e exclude covered by PortalRequestTypesTest::testATypeFieldShowsOnlyForItsTypes (phpunit): affectedApp, topic and appToInstall carry a visibleWhen on requestType; environment and requestType carry none

- **GIVEN** the client `createRequest` action
- **WHEN** the portal reads the field configs of `affectedApp`, `topic` and `appToInstall`
- **THEN** each declares `visibleWhen` `{field: requestType, op: in, value: [...]}` with the types that ask for it (`affectedApp`: bug and storing; `topic`: vraag; `appToInstall`: aanvraag)
- **AND** `environment`, which every type asks for, has no condition and always shows

#### Scenario: The type is a card group and the per-type lists are pills
@e2e exclude covered by PortalRequestTypesTest::testTheTypeIsACardGroupAndTheListsArePills (phpunit): requestType declares widget choices; environment, affectedApp, topic and appToInstall declare widget pills

- **GIVEN** the client `createRequest` action
- **WHEN** the portal reads the field configs of the request type fields
- **THEN** `requestType` declares `widget: choices` (a radio card group)
- **AND** `environment`, `affectedApp`, `topic` and `appToInstall` declare `widget: pills` (choice pills), which a portal without that widget drops for its default select

#### Scenario: A bug or outage asks when and how many; an application asks the wanted start
@e2e exclude covered by PortalRequestTypesTest::testABugAsksWhenAndHowManyAndAnApplicationItsStart (phpunit): noticedAt and impactScope show for bug and storing, desiredStart for aanvraag; the impact list ends with nvt

- **GIVEN** the client `createRequest` action (board conduction/PtTicketNew)
- **WHEN** the portal reads the field configs of `noticedAt`, `impactScope` and `desiredStart`
- **THEN** `noticedAt` ("Wanneer zag je het?", input datetime) and `impactScope` ("Hoeveel mensen last?", pills: Alleen ik, Een paar collega's, Iedereen, N.v.t.) show only for bug and storing
- **AND** `desiredStart` ("Gewenste start", input date) shows only for aanvraag
- **AND** the ticket stores them as `noticedAt`, `impactScope` and `desiredStart`

#### Scenario: The request runs in three steps with attachments as files
@e2e exclude covered by PortalRequestStepsTest::testTheRequestRunsInThreeSteps, testEveryFieldSitsInOneStep and testTheAttachmentsAreAFileField (phpunit): steps Soort en details / Bijlagen / Verstuur (review); attachmentIds is a multiple file field

- **GIVEN** the client `createRequest` action (board conduction/PtTicketNew)
- **WHEN** the portal reads its `steps`
- **THEN** the form runs "Soort en details" (the type, its fields, subject and description), "Bijlagen" (the ticket's `attachmentIds` as a multiple file field of at most 20 MB per file) and a review step "Verstuur"
- **AND** every whitelisted field sits in exactly one step
- **AND** the portal uploads attachments after the ticket is made and never writes `attachmentIds` from the request body

### Requirement: The environment and app of a request come from the client's own environments
The client `createRequest` action SHALL declare `optionsFrom` on stackiq `clientEnvironments` for `environment`
(value `id`, label `host`) and for `affectedApp` (the `apps` list of the environment chosen in `environment`,
value and label `name`), with Anders and N.v.t. after the apps. `environment` SHALL offer no escape values,
because it references a stackiq object. The static app list SHALL stay declared as the fallback.

#### Scenario: The environment is one of the client's own
- GIVEN the client `createRequest` action
- THEN `environment` declares `optionsFrom` with app `stackiq`, collection `clientEnvironments`, value `id` and label `host`
- AND it declares no extra options

#### Scenario: The app follows the chosen environment
@e2e exclude covered by tests/Unit/Portal/PortalRequestTypesTest.php::testTheAppFollowsTheChosenEnvironment (phpunit: `affectedApp` declares `optionsFrom` with list `apps`, dependsOn `environment`, name as value and label, and the extra options Anders and N.v.t. in that order)
- GIVEN the client `createRequest` action
- THEN `affectedApp` declares `optionsFrom` with list `apps`, dependsOn `environment`, value and label `name`
- AND its extra options are Anders and N.v.t., in that order

### Requirement: A contract carries its terms and signers

`salesContract` SHALL declare `responseTimeHours`, `availability` (0 to 100), `paymentTermDays`, `pageCount`, a `signers` list of `{name, state (waiting|signed), signedAt}`, and `preparedBy`, `preparedByName` and `preparedAt`. The portal's `clientContracts` collection SHALL project all of them except `preparedBy`. The contract's Terms widget SHALL show them.

#### Scenario: The contract holds its terms
- **GIVEN** a `salesContract` in pipelinq
- **WHEN** it is read through the portal
- **THEN** it has a response time, an availability, a payment term in days and a page count, next to its dates and price

#### Scenario: The contract names who signs
- **GIVEN** a contract that waits for signatures
- **WHEN** it is read through the portal
- **THEN** it lists each signer with a name and a state (signed with date, or waiting)

#### Scenario: Who prepared it
- **GIVEN** a contract made ready by an employee
- **WHEN** it is read through the portal
- **THEN** it shows that employee's display name and the date it was made ready, and not their user id

### Requirement: An organisation reads this month's service levels against its targets

The client audience contribution SHALL declare a `serviceLevels` block on the `clientOrganisation` collection (the organisation's own record, scoped `id` = `clientId`), backed by the provider method `clientServiceLevels`, which portaliq calls with the organisation id it has proven to be the caller's. For the current calendar month it SHALL return, per target kind (`firstResponse`, `resolution`), the agreed duration from the organisation's SLA policy, the average measured duration over the organisation's request tickets whose first answer (for `firstResponse`) or resolution (for `resolution`) fell in that month, the number of tickets measured, and the margin (target minus average). Only tickets whose `client` is the caller's `clientId` SHALL be read or counted. A kind with no measured ticket SHALL carry its target and no average.

#### Scenario: The month against the targets
@e2e exclude the figures are computed server-side and portaliq does not render the block yet (portaliq#5104 task 4); covered by ClientServiceLevelsTest::testTheMonthAgainstTheTargets (phpunit): three tickets answered this month in 1, 2 and 2 hours against a 4-hour target read PT1H40M average, 3 measured, PT2H20M margin; a ticket answered last month is left out.
- **GIVEN** Gemeente Zuiddrecht's first-response target is 4 hours, and its request tickets first answered this month took 1 hour, 2 hours and 2 hours on average 1 hour 40
- **WHEN** Fatima's portal reads the `serviceLevels` block of her organisation
- **THEN** the firstResponse row reads target PT4H, average PT1H40M, 3 tickets measured, margin PT2H20M

#### Scenario: Another organisation's tickets are not counted
@e2e exclude the figures are computed server-side and portaliq does not render the block yet (portaliq#5104 task 4); covered by ClientServiceLevelsTest::testAnotherOrganisationsTicketsAreNotCounted (phpunit): another organisation's ticket is not counted, even when the register read returns it.
- **GIVEN** Gemeente Noorderwaard has request tickets answered this month
- **WHEN** Fatima's portal reads the `serviceLevels` block of her organisation
- **THEN** none of Noorderwaard's tickets is measured or counted

#### Scenario: Nothing measured yet this month
@e2e exclude the figures are computed server-side and portaliq does not render the block yet (portaliq#5104 task 4); covered by ClientServiceLevelsTest::testNothingMeasuredYetThisMonth (phpunit): with no ticket resolved this month the resolution row carries its target, no average, 0 measured and no margin.
- **GIVEN** no request ticket of Gemeente Zuiddrecht was resolved this month
- **WHEN** Fatima's portal reads the `serviceLevels` block of her organisation
- **THEN** the resolution row carries its target, no average and 0 tickets measured
