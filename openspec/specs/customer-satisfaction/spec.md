# customer-satisfaction Specification

## Purpose
The satisfaction loop with a customer: a survey sent after an interaction on a single-use link, answered on a public page with a standing opt-out, a follow-up task when the answer is unhappy, and the figures that show how many people answer and how a client feels over time.

## Requirements

### Requirement: Survey Invitation Schema Registration

The system MUST register a `satisfactionSurveyInvitation` schema in the pipelinq register carrying a unique per-invitation response token, survey reference, recipient contact reference (the existing `contact` schema's `contactsUid` — never an app-local customer record), triggering entity linkage, channel, lifecycle status (`scheduled`, `sent`, `responded`, `expired`, `suppressed`, `failed`), timestamps, and suppression reason. The `surveyResponse` schema MUST gain an optional `invitationRef` and the `contact` schema MUST gain a `surveyOptOut` boolean.

**Feature tier**: MVP

#### Scenario: Schema registration

- WHEN the repair step runs
- THEN the `satisfactionSurveyInvitation` schema MUST exist in the pipelinq register with all listed properties
- AND `surveyResponse.invitationRef` and `contact.surveyOptOut` MUST be present on the existing schemas
- @e2e exclude a register import; covered by the fragment and the repair step

---

### Requirement: Configurable Survey Dispatch Rules

Admins MUST be able to configure dispatch rules — trigger (entity type + terminal status, optional channel filter), target survey, delivery channel, send delay, per-contact cooldown days, and token expiry days — from the survey settings UI, without code changes.

**Feature tier**: MVP

#### Scenario: Create a dispatch rule

- GIVEN an admin in the survey settings view
- WHEN they create a rule "contactmoment closed → KTO survey, email, delay 60 minutes, cooldown 30 days"
- THEN the rule MUST be persisted in app configuration and listed as enabled

#### Scenario: Disabled rule is inert
@e2e exclude covered by SurveyDispatchServiceTest::testADisabledRuleIsInert (phpunit): a disabled rule matches no completed contactmoment, so no invitation is created for it.

- GIVEN a dispatch rule that is disabled
- WHEN a matching interaction completes
- THEN no `satisfactionSurveyInvitation` MUST be created for that rule

---

### Requirement: Automated Invitation Dispatch on Interaction Completion

The system MUST create a `satisfactionSurveyInvitation` with a unique token when a tracked interaction (contactmoment, request, complaint) reaches a terminal status matching an enabled dispatch rule, and MUST deliver the personalized response link through the configured channel after the rule's delay. Channel delivery failure MUST mark the invitation `failed` and MUST NOT block or roll back the triggering interaction's save.

**Feature tier**: MVP

#### Scenario: Contactmoment closure triggers an email invitation
@e2e exclude covered by SurveyInvitationSenderTest::testTheLinkOpensThePublicSurveyPage (phpunit): the email an invitation sends links to `/index.php/apps/pipelinq/portal/survey/{token}`, the public survey page, with the token URL-encoded; SurveyInvitationSenderTest::testEveryWayASendEnds checks the mail's text and the sent and failed outcomes.

- GIVEN an enabled rule "contactmoment closed → KTO survey via email, delay 0"
- AND a contactmoment linked to a contact with an email address
- WHEN the contactmoment status is set to closed
- THEN a `satisfactionSurveyInvitation` MUST be created with a unique token, `channel = email`, and the contact's `contactsUid`
- AND on the next dispatch run an email containing the link `/apps/pipelinq/portal/survey/{token}` MUST be sent
- AND the invitation status MUST become `sent` with `sentAt` populated

#### Scenario: Delivery failure does not break the interaction
@e2e exclude covered by SurveyInvitationDispatchJobTest::testAFailedHandOffIsMarkedFailed and SurveyDispatchListenerEdgesTest::testAFailingDeferralIsLoggedAndSwallowed (phpunit): the invitation is written after the interaction's own save, a hand-off that refuses or throws is stored as `failed` and logged, and a failing deferral is logged and never reaches the save; writing another status for a throwing hand-off, or letting the deferral error escape, fails them.

- GIVEN a matching rule whose channel hand-off throws
- WHEN the interaction completes
- THEN the interaction save MUST succeed unaffected
- AND the invitation MUST be persisted with status `failed`

---

### Requirement: Tokenized Invitation Response Collection

The public survey endpoint MUST accept per-invitation tokens: render the survey for a `sent`, unexpired invitation; on submission create a `surveyResponse` carrying `invitationRef` and the invitation's entity and contact linkage; and flip the invitation to `responded`. Responded or expired tokens MUST be rejected for further submissions. The V1 per-survey token path MUST keep working unchanged.

**Feature tier**: MVP

#### Scenario: Submit via invitation link

- GIVEN a `sent` invitation with a valid token
- WHEN the respondent opens the link and submits required answers
- THEN a `surveyResponse` MUST be created with `invitationRef` set and linked to the invitation's entity
- AND the invitation MUST have `status = responded`, `respondedAt` and `responseRef` populated
- e2e: `tests/e2e/customer-satisfaction.spec.ts`

#### Scenario: Single use enforced

- GIVEN an invitation with `status = responded`
- WHEN its token is used again
- THEN the submission MUST be rejected and no second `surveyResponse` MUST be created
- e2e: `tests/e2e/customer-satisfaction.spec.ts`

#### Scenario: Expired token
@e2e exclude covered by SurveyResponseServiceTest::testAnExpiredTokenOpensAClosedPage (phpunit): a token past its expiresAt answers 410 with state expired, the closed page instead of the form.

- GIVEN an invitation whose `expiresAt` is in the past
- WHEN the link is opened
- THEN a "survey closed" page MUST be shown instead of the form

---

### Requirement: Survey-Fatigue Throttling and Opt-Out

The system MUST suppress dispatch when the contact was sent any survey invitation within the matching rule's cooldown window, or when the contact's `surveyOptOut` is true; suppressed dispatches MUST be persisted as invitations with `status = suppressed` and a machine-readable `suppressionReason`. The public survey form MUST offer an opt-out control that sets `surveyOptOut` on the contact.

**Feature tier**: MVP

#### Scenario: Cooldown suppression across surveys
@e2e exclude covered by SurveyDispatchServiceTest::testTheCooldownCountsAcrossSurveys (phpunit): an invitation from another survey inside the 30-day cooldown persists the new one as suppressed with suppressionReason cooldown.

- GIVEN a contact who received any survey invitation 5 days ago
- AND a matching rule with `cooldownDays = 30`
- WHEN another tracked interaction for that contact completes
- THEN no message MUST be sent
- AND an invitation MUST be persisted with `status = suppressed` and `suppressionReason = cooldown`

#### Scenario: Permanent opt-out
@e2e exclude covered by SurveyDispatchServiceTest::testAnOptedOutContactIsSuppressed (phpunit): a contact with surveyOptOut gets a suppressed invitation with reason opt-out.

- GIVEN a contact with `surveyOptOut = true`
- WHEN any dispatch rule matches an interaction for that contact
- THEN the invitation MUST be suppressed with reason `opt-out`

#### Scenario: Respondent opts out from the public form
<!-- @e2e exclude covered by tests/Unit/Service/SurveyResponseServiceTest.php::testTickingTheOptOutControlFlagsTheLinkedContact (phpunit): a submit with the opt-out ticked writes the linked contact with surveyOptOut true, and without the tick writes no contact. The tick control on the public form is a browser surface and stays with ConductionNL/pipelinq#5603. -->

- GIVEN a respondent on the public survey form
- WHEN they tick the opt-out control and submit
- THEN the linked contact's `surveyOptOut` MUST be set to true

---

### Requirement: Response-Rate Analytics

The survey analytics view MUST report invitations sent, responses received, and response rate per survey, per channel, and per period, computed from `satisfactionSurveyInvitation` objects. Suppressed and failed invitations MUST be excluded from the response-rate denominator but visible as separate counts.

**Feature tier**: MVP

#### Scenario: Response rate computed from invitations
@e2e exclude covered by SurveyDispatchServiceTest::testTheResponseRateExcludesSuppressedAndFailed (phpunit): 40 sent, 10 responded, 5 suppressed and 1 failed give delivered 50, rate 20% and suppressed 5 and failed 1 counted apart.

- GIVEN a survey with 40 invitations of status `sent`, 10 `responded`, 5 `suppressed`, 1 `failed`
- WHEN the analytics view loads
- THEN the response rate MUST display 20% (10 of 50 delivered)
- AND suppressed (5) and failed (1) MUST be shown as separate counts, outside the denominator
- e2e: `tests/e2e/customer-satisfaction.spec.ts`

---

### Requirement: Detractor Closed-Loop Follow-Up

When a `surveyResponse` contains an NPS answer of 6 or lower, or a 1–5 rating answer at or below the configured threshold (default 2), the system MUST create a My Work follow-up task assigned to the linked client's owner (fallback: a configured default assignee) referencing the response, and a notification MUST be emitted via the x-openregister-notifications schema-rule dialect (ADR-031) — never via imperative dispatch in app code.

**Feature tier**: MVP

#### Scenario: Detractor response creates a follow-up task
@e2e exclude covered by DetractorFollowUpServiceTest::testADetractorRaisesATaskForTheOwner (phpunit): an NPS 3 response for a client owned by maria writes a follow-up task assigned to maria for the client carrying the verbatim answer; testNoNotificationIsDispatchedImperatively shows the notification is left to the OR engine.

- GIVEN a client owned by user `maria`
- WHEN a response linked to that client is submitted with NPS answer 3
- THEN a follow-up task MUST appear in `maria`'s My Work queue referencing the response
- AND `maria` MUST receive a Nextcloud notification produced by the OR notification engine

#### Scenario: Promoter response stays silent
@e2e exclude covered by DetractorFollowUpServiceTest::testAPromoterStaysSilent (phpunit): an NPS 9 response with high ratings creates no follow-up task.

- WHEN a response is submitted with NPS answer 9 and all ratings above threshold
- THEN no follow-up task and no detractor notification MUST be created

#### Scenario: Ownerless client falls back to default assignee
@e2e exclude covered by DetractorFollowUpServiceTest::testAnOwnerlessClientFallsBackToTheDefaultAssignee (phpunit): a detractor for a client without owner assigns the task to the configured default assignee.

- GIVEN a detractor response linked to a client without an owner
- AND a configured default assignee `jan`
- WHEN the response is processed
- THEN the follow-up task MUST be assigned to `jan`

---

### Requirement: Feature Documentation Conformance

The feature documentation MUST reflect implementation reality: `docs/Features/customer-satisfaction.md` MUST describe V1 as implemented and this change's closed-loop scope with its actual status, and `docs/Features/terugbel-taakbeheer.md` MUST reference the `callback-management` capability instead of claiming an unbacked "Planned" feature.

**Feature tier**: MVP

#### Scenario: Docs no longer claim Planned for shipped capabilities

- WHEN the docs pages are rendered
- THEN `customer-satisfaction.md` MUST NOT carry a bare "Status: Planned" for the V1 engine
- AND `terugbel-taakbeheer.md` MUST point readers at `callback-management`
