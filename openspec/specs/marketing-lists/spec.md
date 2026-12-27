---
status: in-progress
---

# marketing-lists Specification

**Spec refs**: `docs/Technical/marketing-architecture.md` (rule 1, unsubscribes are ours; rule 4, no secret on an OpenRegister object), hydra ADR-031 (declare it in the schema where an extension fits), ADR-064 (secrets live in the broker, not in objects), ADR-082 (a public endpoint is throttled, and the attribute alone does nothing), ADR-108 (which public surface stays on the leaf app)

**OpenSpec changes**:
- `marketing-lists-and-double-opt-in` (in progress) — establishes the capability: the `mailingList` and `subscription` schemas, the signed confirm, unsubscribe and preference endpoints, the soft opt-in import, and a mailing list as a blast audience. The requirement text below mirrors the in-flight change delta and becomes authoritative once that change archives.

## Purpose

Mailing lists a person can join and leave on their own. A list holds its own sender identity and opt-in mode, a subscription records one person's membership with the ground it rests on, and four signed public endpoints let a recipient subscribe, confirm, unsubscribe and manage preferences without a Nextcloud account.

## Requirements

### Requirement: A Mailing List Carries Its Own Sender Identity and Opt-In Mode

A mailing list SHALL carry the sender name, sender address, reply-to address and postal footer used for every mailing sent to it, and an opt-in mode of either `double` or `soft`. New lists SHALL default to `double`. A list SHALL declare whether it accepts public signup; a list that does not SHALL refuse the public subscribe endpoint.

#### Scenario: A new list defaults to double opt-in

- **WHEN** a marketer creates a mailing list without naming an opt-in mode
- **THEN** the list SHALL be stored with `optInMode` `double`
- **AND** its status SHALL be `active` and its subscription counts SHALL be zero

#### Scenario: Public signup is refused on a closed list
@e2e exclude covered by SubscriptionServiceTest::testClosedListRefusesPublicSignup and ListPublicControllerTest::testSubscribeAnswersTheSameForMissingAndClosedLists (phpunit): a list with `publicSignup` false answers not-found and stores no subscription, and the subscribe endpoint turns not-found into HTTP 404 (mutation-checked: switching the `publicSignup` check off turns the first test red); backend behaviour with no browser surface.

- **GIVEN** a mailing list with `publicSignup` false
- **WHEN** the public subscribe endpoint is called for that list
- **THEN** the response SHALL be 404 and no subscription SHALL be created

#### Scenario: A list without a postal footer cannot be created

- **WHEN** a marketer creates a mailing list with no `footerAddress` and no `senderEmail`
- **THEN** the request SHALL be refused with a validation error naming the missing field
- **AND** no mailing list SHALL be stored

### Requirement: Self-Service Subscribe Creates a Pending Subscription

A public subscribe SHALL create a subscription in state `pending`, never `confirmed`, and SHALL send exactly one confirmation mail carrying a signed, single-use confirmation link. The endpoint SHALL answer the same way whether the address is new, already pending or already confirmed, so it cannot be used to test whether an address is on a list. A submission that fills the honeypot field SHALL be discarded silently.

#### Scenario: Subscribe creates a pending subscription and mails the link
@e2e exclude covered in part by SubscriptionServiceTest::testSubscribeCreatesPendingAndMailsOneLink and ListPublicControllerTest::testAcceptedSignupRevealsNothingAboutTheAddress (phpunit): a new address is stored `pending` with source `public-signup` and exactly one mail goes to it, and an accepted signup answers 202 with a message that does not contain the address; that the answer is the same for an address already known is not asserted.

- **GIVEN** a mailing list with `publicSignup` true and `optInMode` `double`
- **WHEN** the public subscribe endpoint receives an address that is not yet on the list
- **THEN** a subscription SHALL be stored with `state` `pending`, the submitted address and source `public-signup`
- **AND** one confirmation mail SHALL be sent to that address
- **AND** the response SHALL be 202 with a message that does not reveal whether the address was already known

#### Scenario: The honeypot field discards an automated submission
@e2e exclude covered by SubscriptionServiceTest::testHoneypotIsDiscardedAndIndistinguishable (phpunit): a filled honeypot stores no subscription, sends no mail and returns the same `accepted` status a real submission gets, which the endpoint answers with 202 (mutation-checked: switching the honeypot guard off turns the test red).

- **GIVEN** a mailing list open to public signup
- **WHEN** the subscribe endpoint receives a submission whose honeypot field is not empty
- **THEN** no subscription SHALL be created and no mail SHALL be sent
- **AND** the response SHALL be the same 202 an accepted submission receives

#### Scenario: Subscribing twice does not create a second membership
@e2e exclude covered in part by SubscriptionServiceTest::testSubscribingTwiceKeepsOneMembership (phpunit): a second subscribe for the same address leaves one subscription on the list and sends a second confirmation mail; that the second link differs from the first is not asserted.

- **GIVEN** a subscription already in state `pending` for an address on a list
- **WHEN** the same address subscribes again
- **THEN** the existing subscription SHALL be reused and a fresh confirmation link SHALL be issued
- **AND** the list SHALL still hold exactly one subscription for that address

### Requirement: A Confirmation Token Is Verified Before a Subscription Is Confirmed

Confirmation SHALL require a token whose signature verifies and whose nonce matches the digest stored on the subscription. The subscription SHALL store only the digest, never the token. A token that is malformed, expired, wrongly signed or already used SHALL leave the subscription untouched. On success the subscription SHALL move to `confirmed`, the stored digest SHALL be cleared so the link cannot be replayed, and a consent record SHALL be written for that contact, channel and list.

#### Scenario: A valid token confirms the subscription and writes consent
@e2e exclude covered by SubscriptionServiceTest::testConfirmMovesToConfirmedAndWritesConsent and ListPublicControllerTest::testSuccessfulConfirmIsNotCounted (phpunit): confirming a pending subscription's token sets it confirmed with confirmedAt and writes one list consent with lawful basis consent and source double-opt-in; the confirm page answers 200 naming the list Nieuwsbrief.


- **GIVEN** a subscription in state `pending` whose confirmation link has not been used
- **WHEN** the confirm endpoint receives that link
- **THEN** the subscription SHALL move to `confirmed` with `confirmedAt` set
- **AND** a consent record SHALL exist for that contact and list with lawful basis `consent` and source `double-opt-in`
- **AND** a confirmation page SHALL be rendered naming the list

#### Scenario: A tampered token confirms nothing
@e2e exclude covered by ListTokenServiceTest::testTamperedPayloadIsRefused, ListPublicControllerTest::testConfirmRejectedTokenRegistersAttempt and SubscriptionServiceTest::testConfirmRefusesAWrongNonceEvenWhenWellSigned (phpunit): a token whose payload was edited after signing does not verify, an invalid confirmation answers 410 and registers one attempt with the throttler, and a refused token leaves the subscription `pending`.

- **GIVEN** a subscription in state `pending`
- **WHEN** the confirm endpoint receives a token whose payload was edited after signing
- **THEN** the response SHALL be 410 and the subscription SHALL still be `pending`
- **AND** the rejected attempt SHALL be registered with the throttler

#### Scenario: A confirmation link cannot be used twice
@e2e exclude covered by SubscriptionServiceTest::testConfirmationLinkCannotBeSpentTwice (phpunit): the second use of the same token answers invalid and only one consent record is ever written; ListPublicControllerTest::testConfirmRejectedTokenRegistersAttempt asserts an invalid answer is page status 410


- **GIVEN** a subscription already confirmed through its link
- **WHEN** the same link is opened again
- **THEN** the response SHALL be 410 and nothing about the subscription SHALL change
@e2e exclude covered by SubscriptionServiceTest::testConfirmationLinkCannotBeSpentTwice and ListPublicControllerTest::testConfirmRejectedTokenRegistersAttempt (phpunit): the second use of a spent link answers invalid and writes no second consent, and the endpoint answers an invalid link with 410 (mutation-checked: removing both the digest and the state guards turns the first red, the 410 mapping turns the second red)

### Requirement: A Pending Subscription Never Receives a Blast

When a blast names a mailing list as its audience, the recipients SHALL be exactly the subscriptions in state `confirmed` whose list consent has not been withdrawn. A subscription in state `pending`, `unsubscribed` or `bounced` SHALL never be queued.

#### Scenario: Only confirmed subscribers are queued


- **GIVEN** a mailing list holding one confirmed, one pending and one unsubscribed subscription
- **WHEN** a blast targeting that list is sent
- **THEN** exactly one delivery SHALL be queued, for the confirmed subscriber
- **AND** the send summary SHALL report the other two as skipped for want of consent
@e2e exclude covered by SubscriptionServiceTest::testOnlyConfirmedMembersReachABlast (phpunit): of one confirmed, one pending, one unsubscribed and one bounced membership only the confirmed contact is in the blast audience and the other three are listed as skipped (mutation-checked on the state filter); the test reads the audience, not the queued deliveries, and has a bounced row the scenario does not

### Requirement: Unsubscribe Is First Party and Takes One Click

Every mailing SHALL carry an unsubscribe link served by Pipelinq. A GET on that link SHALL render a confirmation page and change nothing. A POST on the same link SHALL move the subscription to `unsubscribed`, record the withdrawal in the consent ledger and answer 200 without a redirect, so an RFC 8058 `List-Unsubscribe-Post` header can name it. An unsubscribe SHALL also be available across every list a contact is on.

#### Scenario: One click unsubscribes and withdraws consent
@e2e exclude covered in part by SubscriptionServiceTest::testUnsubscribeClosesTheMembershipAndWithdrawsListConsent and ListPublicControllerTest::testOneClickUnsubscribeAnswersTwoHundred (phpunit): posting the unsubscribe link moves the subscription to `unsubscribed`, records one withdrawal for that list with reason `user-unsubscribed` and answers 200; the `unsubscribedAt` timestamp and the skipping of a queued delivery are not asserted here.

- **GIVEN** a confirmed subscription and its unsubscribe link
- **WHEN** the link is posted to
- **THEN** the subscription SHALL move to `unsubscribed` with `unsubscribedAt` set
- **AND** the consent record for that contact and list SHALL carry `withdrawnAt` and reason `user-unsubscribed`
- **AND** any queued delivery for that contact SHALL be skipped before it is sent

#### Scenario: Opening the link changes nothing
@e2e exclude covered in part by ListPublicControllerTest::testUnsubscribePageRendersAFormAndChangesNothing (phpunit): a GET renders a page with a post form naming the list and never calls the unsubscribe; that the subscription is still `confirmed` follows from that and is not read back from storage.

- **GIVEN** a confirmed subscription and its unsubscribe link
- **WHEN** the link is opened with GET
- **THEN** a page SHALL be rendered naming the list and offering a confirm button
- **AND** the subscription SHALL still be `confirmed`

#### Scenario: A global unsubscribe leaves every list
@e2e exclude covered by SubscriptionServiceTest::testGlobalUnsubscribeLeavesEveryList (phpunit): a contact confirmed on two lists who unsubscribes with the global flag has every subscription `unsubscribed` and one withdrawal recorded per list; the test uses two lists, not three.

- **GIVEN** a contact confirmed on three mailing lists
- **WHEN** the unsubscribe link is posted to with the global flag set
- **THEN** all three subscriptions SHALL move to `unsubscribed`
- **AND** a withdrawal SHALL be recorded for each list

### Requirement: Soft Opt-In Records Its Ground and the Objection Offered

An existing customer MAY be added to a list without double opt-in, only on a list whose `optInMode` is `soft`, and only when the import records the lawful ground and states that an objection was offered. An import that does not record the objection SHALL be refused. A soft opt-in subscription SHALL be stored as `confirmed` with lawful basis `soft-opt-in`.

#### Scenario: A soft opt-in import records its evidence

- **GIVEN** a mailing list with `optInMode` `soft` and an existing customer contact
- **WHEN** the import runs with the objection recorded as offered
- **THEN** a subscription SHALL be stored as `confirmed` with `lawfulBasis` `soft-opt-in` and source `soft-opt-in-import`
- **AND** a consent record SHALL carry the same basis, the list id and the evidence naming when and how the objection was offered

#### Scenario: An import without the objection is refused

- **GIVEN** a mailing list with `optInMode` `soft`
- **WHEN** the import runs without recording that an objection was offered
- **THEN** the request SHALL be refused with a validation error and no subscription SHALL be stored

#### Scenario: Soft opt-in is refused on a double opt-in list

- **GIVEN** a mailing list with `optInMode` `double`
- **WHEN** a soft opt-in import is attempted for that list
- **THEN** the request SHALL be refused and the contact SHALL be told to subscribe through the confirmation flow

### Requirement: The Preference Centre Shows and Saves a Subscriber's Lists

A signed preference link SHALL open a page listing every mailing list the contact may hold, each showing whether the contact is on it. Saving SHALL confirm the lists that were selected and unsubscribe the lists that were not, in one call, writing the consent ledger for each change. The page SHALL never reveal a contact identifier or an address belonging to anyone else.

#### Scenario: The preference centre lists the contact's lists

- **GIVEN** a contact confirmed on one list and unsubscribed from another
- **WHEN** the preference link is opened
- **THEN** both lists SHALL be shown with their current state and no other contact's data

#### Scenario: Saving preferences confirms and unsubscribes in one call

- **GIVEN** a contact confirmed on list A and not on list B
- **WHEN** preferences are saved with B selected and A cleared
- **THEN** the subscription on B SHALL be `confirmed` and the subscription on A SHALL be `unsubscribed`
- **AND** a consent record SHALL be written for B and a withdrawal recorded for A

### Requirement: Public List Endpoints Are Throttled and Fail Closed

Every public list endpoint SHALL be reachable without a session, SHALL carry an anonymous rate limit, and SHALL register a rejected token with the brute-force throttler. A missing list, a missing subscription and an unusable token SHALL be answered the same way, so the endpoints cannot be used to enumerate lists or addresses.

#### Scenario: A rejected token is counted
@e2e exclude covered in part by ListPublicControllerTest::testConfirmRejectedTokenRegistersAttempt, ::testUnsubscribeRejectedTokenRegistersAttempt and ::testPreferencesRejectedTokenRegistersAttempt (phpunit): an invalid token on the confirm, unsubscribe and preference routes answers 410 and registers one attempt with the throttler, and a successful confirmation is not counted (::testSuccessfulConfirmIsNotCounted); that the message names no list and no address is not asserted.


- **WHEN** any public list endpoint receives a token that does not verify
- **THEN** the attempt SHALL be registered with the throttler for the caller address
- **AND** the response SHALL be 410 with a message that names no list and no address

#### Scenario: A missing list answers like a closed one

- **WHEN** the public subscribe endpoint is called with a list id that does not exist
- **THEN** the response SHALL be 404 with the same body a list closed to public signup returns

### Requirement: The Subscribers table fits its card

The mailing list's Subscribers table SHALL fit the width of its card, with its heads drawn as labels and a small filter
button on the card's ground, and SHALL show the "Subscribers" heading once.

#### Scenario: Board PqMailingList subscribers table fits

- **WHEN** a user opens a mailing list with six subscribers at a 1440px viewport
- **THEN** every column, Bevestigd included, sits inside the Subscribers card
- **AND** the head row is about 42px tall, with no boxed buttons
- **AND** "Subscribers" appears once, as the card's title
- **AND** the list details run in two columns

### Requirement: The mailing list page is the board

The mailing list page SHALL show every list detail in its details card without a "show all" step, SHALL show History on
top of the side column with the three newest changes and no reads, SHALL draw the sign-up form and the subscriber
preview as titled cards, and SHALL head the Subscribers card with its subtitle and Refresh.

#### Scenario: PqMailingList

- **WHEN** a user opens a mailing list
- **THEN** the page shows the Lijstgegevens card with seven details, Geschiedenis first in the side column, and the
  Abonnees card with "Abonnees op deze lijst" and Vernieuwen in its header

### Requirement: A mailing list's subscribers read by name

The list's subscriptions endpoint SHALL give each row whose contact is a known contact person or client that record's full
name, and SHALL leave a row with no known contact as its address.

#### Scenario: A known contact and a public signup

- **GIVEN** a confirmed subscription of a client named Bakkerij De Graaf and a pending public signup
- **THEN** the first row reads "Bakkerij De Graaf" above its address and the second its address alone

### Requirement: A list's sign-ups are managed from the list

The mailing list page SHALL offer "Manage sign-ups": send an address the list's own confirmation link, which leaves the
person pending until they open it, and take a member who is a known contact off this list.

#### Scenario: A new sign-up from the list

- **WHEN** a colleague sends the confirmation link to nieuw@ondernemer.example
- **THEN** the list's confirmation mail goes out and the address shows as waiting for confirmation once it is stored

### Requirement: The subscribers can be sorted and filtered

The Subscribers table SHALL sort on every column, turning the order around on a second press, and SHALL filter every
column on the values its rows hold.

#### Scenario: Sorting and filtering subscribers
- GIVEN a mailing list with 40 subscribers
- WHEN the user presses the Subscribed on column header twice
- THEN the rows are ordered newest first after the second press
- AND filtering the Status column on "Confirmed" shows only confirmed subscribers

### Requirement: The header names the confirmed subscribers and who made the list

The mailing list page's header line SHALL read the count of confirmed subscribers, who created the list and when.

#### Scenario: The header line
- GIVEN a mailing list with 128 confirmed subscribers, created by Sanne de Vries on 3 October 2026
- WHEN the user opens the mailing list page
- THEN the header line names the 128 confirmed subscribers, Sanne de Vries and 3 October 2026

### Requirement: The list details card carries its title

The mailing list page's Overview tab SHALL head the list details with their title, "Lijstgegevens" in Dutch.

#### Scenario: Board PqMailingList details card title
@e2e exclude covered by tests/vitest/mailingListPage.spec.js 'heads the Overview tab with the Lijstgegevens title' (vitest): the mailing list's Overview tab shows the 'List details' card title (nl 'Lijstgegevens')

- **WHEN** a user opens a mailing list
- **THEN** the Overview tab reads "Lijstgegevens" above the sender, reply and sign-up fields
