# dossier-questions Specification

## Purpose
The resident reads their question in full on the portal and replies there.
pipelinq's part of hydra `woo-citizen-journey` J4.2 and J4.3.

## Requirements

### Requirement: A resident reads their question, the dossier it was about and the answers (REQ-QDP-001)

The Vragen page SHALL show the question the resident selects. Its detail SHALL
show the subject, the status and when it was asked, a timeline under the heading
"Uw vraag en de antwoorden" with the question, every answer and every reply, each
with its moment, and under "Documenten bij uw dossier" the documents of the
dossier as they were when the resident asked, each with its public link when it
had one. Every answer the employee saves SHALL be kept with
its moment in `portalAnswers`. Internal notes SHALL never be shown.

#### Scenario: Two answers and a reply
@e2e exclude covered by QuestionDetailServiceTest::testTheTimelineHoldsTheQuestionEveryAnswerAndTheReplies (phpunit): the timeline the portal draws holds the question, both answers and the reply at their own moments and leaves the internal note out
- **GIVEN** a question answered "We zoeken het uit." on 28 September and "In november." on 29 September, and replied to with "Dank u." on 30 September
- **WHEN** the resident opens it on the Vragen page
- **THEN** the timeline shows the question, both answers and the reply, each at its own moment, and not the internal note
- test: PHPUnit `tests/Unit/Service/Portal/QuestionDetailServiceTest.php` ("the timeline holds the question every answer and the replies")

#### Scenario: The employee answers again
@e2e exclude covered by QuestionAnsweredNoticeTest::testTheMessageSaysTheQuestionWasAnsweredAndOpensIt (phpunit): saving the answer writes 'Uw vraag is beantwoord' to the resident's inbox with a link to the question
- **GIVEN** a question with one answer
- **WHEN** the employee saves the same answer, and then a new one
- **THEN** `portalAnswers` holds the first answer with its own moment and the new one, and nothing twice
- test: vitest `tests/vitest/dossierQuestionSections.spec.js` ("keeps every answer with its date")

#### Scenario: The page declares the detail
@e2e exclude covered by PortalContributionProviderTest::testTheQuestionsPageShowsTheSelectedQuestion (phpunit): the Vragen page ends with the myQuestions detail block naming questionTimeline and questionDossierItems
- **GIVEN** a resident on the portal
- **WHEN** the portal reads pipelinq's contribution
- **THEN** the Vragen page ends with a `detail` block for `myQuestions`, which names `questionTimeline` and `questionDossierItems`
- test: PHPUnit `tests/Unit/Portal/PortalContributionProviderTest.php` ("the questions page shows the selected question")

### Requirement: A converted question links to the Woo request (REQ-QDP-002)

When an employee turned the question into a Woo request, the timeline SHALL
say so, and the question's documents SHALL be led by the Woo request, linked
to the resident's case on the portal.

#### Scenario: The question became a Woo request
@e2e exclude covered by QuestionDetailServiceTest::testAConvertedQuestionLinksToTheWooRequest (phpunit): a converted question's timeline ends with the Woo notice and its first item links to the case on the portal
- **GIVEN** a question with status `converted` and case `case-42`
- **WHEN** the resident opens it
- **THEN** the timeline ends with "Uw vraag is nu een Woo-verzoek." and the first item is "Uw Woo-verzoek", linking to `#open=dossiq/mijnZaken/case-42` on the portal site
- test: PHPUnit `tests/Unit/Service/Portal/QuestionDetailServiceTest.php` ("a converted question links to the woo request")

### Requirement: The reply is offered on the question while it waits for the resident (REQ-QDP-003)

`replyToQuestion` SHALL be offered on the detail of the resident's question
only, and only while its status is `awaiting_customer`. The portal SHALL stamp
the question's id; the resident only writes the reply.

#### Scenario: The employee waits for the resident
- **GIVEN** a question with status `awaiting_customer`
- **WHEN** the resident opens it
- **THEN** "Reageren op het antwoord" shows with one field, "Uw reactie"
- test: PHPUnit `tests/Unit/Portal/PortalContributionProviderTest.php` ("citizen and client may ask and reply"); portaliq `tests/attached-actions.spec.mjs`

#### Scenario: The question is converted
- **GIVEN** a question with status `converted`
- **WHEN** the resident opens it
- **THEN** no reply is offered, and a forged reply is refused with 409
- test: portaliq PHPUnit `tests/Unit/Controller/PortalRowActionControllerTest.php` ("an attached action outside its rowWhen is 409")

### Requirement: Every portal page names its menu group in Dutch
Every page pipelinq contributes MUST carry a `group`: "Vragen en contact" for a resident's own questions, requests
and complaints, "Namens uw organisatie" for a contact person's organisation pages, "Afspraken en klantenkaart" for a
customer. Every page, collection and action label a resident reads MUST be Dutch, and the contribution label MUST
NOT be the app name. A collection shown on a page MUST carry the page's name, and the page's intro text MUST NOT
carry a heading of its own, so the page shows one heading.

#### Scenario: The resident's question pages
- **GIVEN** a resident signed in on the site
- **WHEN** the site builds the menu
- **THEN** "Mijn verzoeken", "Mijn klachten" and "Mijn vragen" MUST sit under "Vragen en contact"
- **AND** the dossier page MUST offer "Stel een vraag over dit dossier"
@e2e exclude covered by PortalContributionProviderTest::testTheResidentReadsTheQuestionPagesInDutchUnderOneGroup (phpunit): the resident's portal manifest carries the requests, complaints and questions pages under 'Vragen en contact' labelled Mijn verzoeken, Mijn klachten and Mijn vragen, and the dossier action reads 'Stel een vraag over dit dossier' (mutation-checked on the group and on the action label); the menu itself is built by the portal runtime from this manifest

### Requirement: A status reads in words
Every portal column that shows a ticket `status` MUST declare `valueLabels` for every status the ticket schema
allows: Ontvangen, In behandeling, Wacht op uw reactie, Opgelost, Afgerond, Afgewezen, Omgezet in een zaak,
Gesloten. On `myQuestions`, `converted` MUST read "Omgezet in een Woo-verzoek".

#### Scenario: A question waits for the resident
- **GIVEN** a question with status `awaiting_customer`
- **WHEN** the resident opens the question, or sees it in "Uw andere vragen"
- **THEN** the status MUST read "Wacht op uw reactie"

### Requirement: The answer notice says the question was answered
When a save changes `customerMessage` to a text on a request ticket on the portal channel that carries a
`portalSubject`, pipelinq MUST write one `portalMessage` in portaliq's register, in Dutch only, with subject "Uw
vraag is beantwoord", a body that names the question and holds an absolute link that opens it on the site
(`/index.php/apps/portaliq/site#open=pipelinq/myQuestions/<id>`), `ruleKey` `pipelinq.question.answered` and
`recordLink` `{app: pipelinq, collection: myQuestions, id: <ticket>}`. The contribution MUST declare that key in
`notifications` and MUST NOT declare a change rule for it. A message that cannot be written MUST NOT fail the save.

#### Scenario: The employee answers
@e2e exclude covered by QuestionAnsweredNoticeTest::testTheMessageSaysTheQuestionWasAnsweredAndOpensIt (phpunit): saving the answer writes 'Uw vraag is beantwoord' to the resident's inbox with a link to the question
- **GIVEN** a resident's question about their dossier
- **WHEN** the KCC employee saves an answer
- **THEN** the resident's inbox MUST hold "Uw vraag is beantwoord" with a link to the question
- **AND** the inbox MUST NOT also hold "<question> is bijgewerkt" for that answer

### Requirement: The ticket list opens on the newest
The Tickets index MUST sort on `occurredAt` descending by default, and the ticket detail MUST show the heading
"Answer to the customer" once, over the employee's own answer. The resident's `portalReplies` MUST sit under their
own heading, "Replies from the customer", never under "Answer to the customer".

#### Scenario: A new ticket
- **GIVEN** a ticket filed today
- **WHEN** an employee opens "All tickets"
- **THEN** it MUST be on the first page

### Requirement: A question asked on the contact page needs its text and is dated

The `askQuestion` action SHALL name its subject and its question in `requiredFields`, so the portal asks both as required, and SHALL name `occurredAt` as its `createdAtField`, so the ticket carries the moment it was asked and Mijn vragen shows it under "Gesteld".

#### Scenario: The question is required
- **GIVEN** a resident opens the question form on the contact page
- **WHEN** the form is drawn
- **THEN** "Uw vraag" carries no "niet verplicht" mark and an empty question is refused

#### Scenario: The question is dated
@e2e exclude covered by PortalContributionProviderTest::testAContactQuestionNeedsItsTextAndIsDated (phpunit): the askQuestion action stamps occurredAt as its createdAtField (never a typed field), and the myQuestions collection shows that occurredAt column, which the portal renders as Gesteld.
- **GIVEN** a resident sends a question from the contact page
- **WHEN** she opens Mijn vragen
- **THEN** "Gesteld" shows the day she asked it

### Requirement: A resident asks a question that is not about a dossier

pipelinq SHALL contribute a create action `askQuestion` to the citizen and client audiences, whether or not opencatalogi is installed. It MUST stamp `ticketType: request`, `channel: portal` and the resident's own reference in `portalSubject` server-side, so the question is listed under Mijn vragen. The resident writes only the subject and the question, both required. The action SHALL ask the portal for the `contact-confirmation` mail with `title` as its topic field, so the mail names the subject and never the question.

#### Scenario: Asking from the contact page
- GIVEN a signed-in resident opens the site's question form bound to `askQuestion`
- WHEN she fills in Onderwerp and Uw vraag and sends
- THEN a request ticket with channel `portal` and her reference is filed
- AND it is listed under Mijn vragen

### Requirement: The question text is required on the portal form

The `askAboutDossier` action MUST name `question` in its `requiredFields`, and `replyToQuestion` MUST name `message`, so the portal marks these fields required and refuses an empty one before it sends, as the receivers do.

#### Scenario: Asking about a dossier
- GIVEN a resident opens "Stel een vraag over dit dossier"
- WHEN the form shows
- THEN "Uw vraag" carries no "(niet verplicht)"
- AND sending without a question names the empty field

### Requirement: A resident asks a question about a dossier they own (REQ-QCD-001)

Implements hydra `woo-citizen-journey` "A question about a dossier MUST carry a
snapshot of the dossier, not access to it".

The portal contribution SHALL offer the endpoint action `askAboutDossier` to
the audiences `citizen` and `client`, and only when opencatalogi is installed.
The receiver SHALL accept the call only with a valid `X-Portal-Subject`
assertion. It SHALL create a `ticket` with `ticketType` `request`, `channel`
`portal`, the assertion's subject reference in `portalSubject`, and a
`subjectReference` snapshot `{type: "opencatalogi.collection", id, title,
items: [{title, url}]}`. Before it creates anything it SHALL check that the
collection's `owner` equals the subject reference. A collection owned by
someone else SHALL answer 404, the same as one that does not exist.

#### Scenario: A resident asks about their own dossier
@e2e exclude covered by DossierQuestionServiceTest::testAResidentAsksAboutTheirOwnDossier (phpunit): the ticket is a portal request with the resident's subject reference holding the dossier and its publication titles and links

- GIVEN a signed-in resident who owns a dossier "Windpark Noord" with three publications
- WHEN they ask "Wanneer valt het besluit over de vergunning?" about it
- THEN a ticket exists with type request, channel portal and the resident's subject reference
- AND its subject reference holds the dossier title and the three publication titles with links

#### Scenario: A resident names someone else's dossier
@e2e exclude covered by DossierQuestionServiceTest::testSomeoneElsesDossierIsNotFoundAndNothingIsWritten and EndpointQuestionControllerTest::testSomeoneElsesDossierIsNotFound (phpunit): 404 and no ticket written

- GIVEN a signed-in resident and a dossier owned by another resident
- WHEN they ask a question about that dossier
- THEN the answer is 404
- AND no ticket is created

#### Scenario: A call without a valid assertion
@e2e exclude covered by EndpointQuestionControllerTest::testNoValidAssertionIsUnauthorisedAndCounted (phpunit): a missing, wrongly signed or malformed assertion answers 401 and never reaches ask or reply

- GIVEN a request to the ask endpoint without a signed portal assertion
- WHEN it arrives
- THEN the answer is 401 and nothing is written

#### Scenario: opencatalogi is not installed
@e2e exclude covered by PortalContributionProviderTest::testNoAskActionWithoutOpenCatalogi (phpunit): without opencatalogi the contribution offers no ask action

- GIVEN pipelinq without opencatalogi
- WHEN portaliq asks for pipelinq's contribution
- THEN the ask action is not offered

### Requirement: The question keeps the dossier as it was when asked (REQ-QCD-002)

Implements hydra `woo-citizen-journey` "A question about a dossier MUST carry a
snapshot of the dossier, not access to it".

`subjectReference` SHALL be written once, when the question is asked. Nothing
in pipelinq SHALL read the dossier again for that ticket.

#### Scenario: The dossier changes after the question
@e2e exclude covered by DossierQuestionServiceTest::testTheSnapshotStaysAsItWasWhenAsked and QuestionDetailServiceTest::testTheItemsAreTheDossierAsItWas (phpunit): the ticket keeps the dossier items as they were when asked

- GIVEN a ticket created from a dossier with three items
- WHEN the resident later removes an item from the dossier
- THEN the ticket still shows the three items as they were when the question was asked

### Requirement: A resident reads their questions and the answers (REQ-QCD-003)

The contribution SHALL offer `citizen` and `client` the collection
`myQuestions`: the resident's own portal request tickets, scoped by
`portalSubject`, projected to `title`, `description`, `status`, `occurredAt`,
`customerMessage`, `portalReplies` and `subjectReference`.

#### Scenario: A resident opens their questions
@e2e exclude covered by PortalContributionProviderTest::testResidentsReadTheirOwnQuestions (phpunit): myQuestions projects title, status, answer and replies and none of notes, assignee, pipeline, stage or priority

- GIVEN a resident with one answered question
- WHEN they open their questions on the portal
- THEN they see the question, its status and the answer
- AND they see no internal notes, assignee or pipeline fields

### Requirement: A resident replies to an answer (REQ-QCD-004)

The contribution SHALL offer `citizen` and `client` the endpoint action
`replyToQuestion`. The receiver SHALL append the reply to the ticket's
`portalReplies` with the time it was sent, and move a ticket that awaits the
customer back to in progress. A ticket that is not the resident's own
question SHALL answer 404.

#### Scenario: A resident replies
@e2e exclude covered by DossierQuestionServiceTest::testAResidentReplies (phpunit): the reply is appended with its time and the ticket's status becomes in_progress (mutation-checked)

- GIVEN a question of the resident with status awaiting_customer and an answer
- WHEN the resident replies "Dank u, ik wacht het besluit af"
- THEN the ticket's replies end with that text and the time it was sent
- AND the ticket's status is in_progress

#### Scenario: A resident replies to someone else's question
@e2e exclude covered by DossierQuestionServiceTest::testAReplyToSomeoneElsesQuestionIsNotFound (phpunit): the reply is refused as not found and nothing is saved

- GIVEN a ticket asked by another resident
- WHEN a resident sends a reply to it
- THEN the answer is 404 and the ticket is unchanged

### Requirement: The resident hears that there is an answer (REQ-QCD-005)

Implements hydra `woo-citizen-journey` "Every answer, decision and alert MUST
reach the resident through portaliq's notice path" (sender side).

The contribution SHALL declare the change rule `pipelinq.question.answered` on
`myQuestions` for the field `customerMessage`, so portaliq writes the inbox
notice and dispatches it by email according to the resident's preferences. The
notice SHALL go to the inbox and by email only, never to Berichtenbox, because
pipelinq stores no BSN. Saving an answer SHALL NOT depend on portaliq being
installed.

#### Scenario: The rule is declared for both audiences

- GIVEN pipelinq with opencatalogi installed
- WHEN portaliq reads the contribution for citizen and for client
- THEN both declare rule pipelinq.question.answered on myQuestions, field customerMessage

#### Scenario: portaliq is not installed
@e2e exclude covered by QuestionAnsweredNoticeTest::testAFailedWriteDoesNotThrow and testTheListenerNeverFailsTheSave (phpunit): a missing portaliq register makes the notice report false without failing the answer's save

- GIVEN pipelinq without portaliq
- WHEN an employee saves an answer
- THEN the answer is saved and nothing fails

### Requirement: The employee sees what the resident asked about (REQ-QCD-006)

Implements hydra `woo-citizen-journey` scenario "An employee sees what the
resident asked about".

TicketDetail SHALL show a ticket's `subjectReference`: the dossier title and
each item's title as a link to the public publication. It SHALL show nothing
for a ticket without one.

#### Scenario: An employee opens a question about a dossier

- GIVEN a question asked about a dossier with three items
- WHEN a KCC employee opens the ticket
- THEN the ticket shows the dossier title and the three items with links

### Requirement: The employee answers from the ticket (REQ-QCD-007)

TicketDetail SHALL offer a request or complaint ticket an answer section: the
resident's replies oldest first, a text field for the message to the resident,
"Antwoord opslaan", and "Opslaan en wachten op een reactie", which also sets the
status to awaiting_customer. Saving SHALL write `customerMessage` on the
ticket.

#### Scenario: An employee answers a question

- GIVEN an open question from a resident
- WHEN the KCC employee writes the answer and chooses "Opslaan en wachten op een reactie"
- THEN the ticket's message to the resident holds the answer
- AND its status is awaiting_customer

### Requirement: The employee turns a question into a Woo request (REQ-QCD-008)

Implements hydra `woo-citizen-journey` "A Woo request MUST be created by one
dossiq path, from the portal and from pipelinq alike" (caller side).

TicketDetail SHALL offer "Omzetten naar Woo-verzoek" on a ticket with a
`subjectReference` that is not yet converted, only when dossiq's
`OCA\Dossiq\Woo\WooRequestIntake` is available. Converting SHALL call
`WooRequestIntake::start()` with the ticket's `portalSubject`, the dossier id,
title and description, `origin` `pipelinq` and the ticket id as
`originReference`, then set the ticket's status to `converted` and its
`caseReference` to the returned case id.

#### Scenario: An employee converts a question
@e2e exclude covered by WooRequestConversionServiceTest::testAnEmployeeConvertsAQuestion (phpunit): dossiq is asked for a Woo request for the same resident and dossier with origin pipelinq, and the ticket becomes converted with the returned case reference

- GIVEN a ticket asked from a dossier
- WHEN the KCC employee converts it into a Woo request
- THEN dossiq is asked to start a Woo request for the same resident and dossier, with origin pipelinq
- AND the ticket's status is converted and it references the returned case

#### Scenario: dossiq is not installed
@e2e exclude covered by WooRequestConversionServiceTest::testWithoutDossiqNothingIsOfferedOrWritten and TicketWooRequestControllerTest::testTheConversionAnswerMapsToHttp (phpunit), with tests/vitest/dossierQuestionSections.spec.js 'is hidden when dossiq cannot take the ticket (REQ-QCD-008)': without dossiq availability says canConvert false so no button renders, convert answers not-available and saves nothing, and the controller maps not-available to 409

- GIVEN pipelinq without dossiq
- WHEN a KCC employee opens a question about a dossier
- THEN no convert action is shown
- AND a direct call to convert answers 409 and changes nothing
