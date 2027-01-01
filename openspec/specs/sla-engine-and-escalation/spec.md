---
status: done
---

# sla-engine-and-escalation Specification

## Purpose
Resolves an immutable SLA policy per tracked object at creation, computes holiday-aware and business-hours deadlines, and pauses and resumes timers on status changes. Drives an idempotent escalation chain across email, notification, WhatsApp, and webhook channels as deadlines are consumed, reconciles silent deadline crossings through a scheduled sweep job, exposes attainment reporting, and records an audited, justification-gated history of policy changes, integrating with OpenRegister object events rather than polling.
## Requirements
### Requirement: Policy resolution at object creation

The engine MUST resolve exactly one `sla_policy` per tracked object at creation time, by matching `appliesTo`, `customerTier`, and `customerScope`, and tie-breaking on `priority` (lower wins) then `validFrom` (newest wins).

`@e2e exclude` in-process policy resolution — `SlaEngineService::resolvePolicyForObject()` runs inside an OpenRegister object-save event and its only externally visible artefact is the object's embedded `slaStatus`, which the listener writes only after the save, in a deferred job. Since pipelinq#2051 the listener maps the unified `ticket` entity type through its `ticketType` discriminator to the SLA type (`request`/`complaint`); the resolution call is asserted by `tests/Unit/Listener/SlaObjectUpdatedListenerTest.php` (`testACreatedTicketResolvesItsPolicyByTicketType`). Snapshot construction and deadline maths asserted by `tests/Unit/Service/SlaEngineServiceTest.php` (`testInitialiseStatusAddsTargets`, `testPolicyIdentityFallback`).

#### Scenario: Gold-tier policy selected over baseline

- **GIVEN** a request is created for customer in `slaTier: gold` and two policies exist:
  - Policy A: `appliesTo: request`, `customerTier: gold`, `priority: 10`
  - Policy B: `appliesTo: request`, `customerTier: *`, `priority: 100`
- **WHEN** the engine evaluates policies
- **THEN** Policy A (gold-tier, lower priority) MUST be selected
- AND `slaStatus.policyId` MUST be set to Policy A's UUID
- AND `slaStatus.targets` MUST be computed using Policy A's target definitions

@e2e exclude covered by SlaPolicyScenariosTest::testGoldTierPolicyIsSelectedOverTheBaseline (phpunit): with a baseline policy (priority 100) and a gold policy (priority 10) a gold customer resolves the gold policy

#### Scenario: Baseline policy selected when no tier match

- **GIVEN** a request is created for customer with no `slaTier` attribute
- AND a baseline policy exists: `appliesTo: request`, `customerTier: *`, `priority: 100`
- **WHEN** the engine evaluates policies
- **THEN** the baseline policy MUST be selected
- AND no error MUST be thrown (default to bronze tier behavior)

@e2e exclude covered by SlaPolicyScenariosTest::testBaselinePolicyIsSelectedWhenTheCustomerHasNoTier (phpunit): a customer without a tier resolves the baseline policy and no error is thrown

#### Scenario: Per-customer override scope

- **GIVEN** a request is created for organisation X with `slaTier: silver`
- AND customer X has a contract Y with `slaTier: gold`
- AND two policies match:
  - Policy A: `appliesTo: request`, `customerTier: gold`, `customerScope: { contractIds: [Y] }`
  - Policy B: `appliesTo: request`, `customerTier: silver`, `customerScope: { organisationIds: [X] }`
- **WHEN** the request is created against contract Y
- **THEN** Policy A (most specific scope: contract > organisation) MUST be selected

@e2e exclude covered by SlaPolicyScenariosTest::testAContractScopeBeatsAnOrganisationScope (phpunit): a gold customer in organisation X on contract Y resolves the contract-scoped policy over the organisation-scoped one

#### Scenario: Tie-breaking by validFrom date

- **GIVEN** two policies match with identical `priority` and `customerTier`, and Policy A has `validFrom: 2026-05-20T00:00:00Z` and Policy B has `validFrom: 2026-05-19T00:00:00Z`
- **WHEN** the engine evaluates on 2026-05-21
- **THEN** Policy A (most recent `validFrom`) MUST be selected

@e2e exclude covered by SlaPolicyScenariosTest::testTheNewestValidFromWinsATie (phpunit): of two equal-priority policies the one with validFrom 2026-05-20 wins over 2026-05-19, in either list order

#### Scenario: Policy immutability per object

- **GIVEN** a request is created with Policy A and `slaStatus.policyId` is set
- **WHEN** the customer's `slaTier` is changed from silver to gold after creation
- **THEN** the request MUST retain its originally resolved Policy A
- AND new requests for the same customer MUST use the new gold-tier policy
- (Only the tier attribute change does not retroactively recompute in-flight SLAs)

### Requirement: Holiday-aware deadline calculation

Deadline computation MUST respect the policy's `holidayCalendar` and `calendar` (business-hours window), excluding Dutch national holidays.


#### Scenario: Business-hours deadline across weekend

@e2e exclude covered by tests/Unit/Service/BusinessHoursCalculatorTest.php::testBusinessHoursWeekendRollover (phpunit): Friday 17:00 plus four business hours lands Monday 13:00

- **GIVEN** a request is opened on Friday 2026-05-17 at 17:00 with a 4-business-hour acknowledgement target and `business-hours` calendar (Mon-Fri 09:00-17:00)
- **WHEN** the engine computes `dueAt`
- **THEN** the deadline MUST be Monday 2026-05-20 at 12:00 (not Saturday or Sunday)
- AND the 4 hours counted MUST be: Friday 17:00-17:00 (0h of remaining Fri), Mon 09:00-13:00 (4h)

#### Scenario: Holiday is skipped in deadline calculation
@e2e exclude covered by BusinessHoursCalendarsTest::testDayAndWeekPartsCountWorkingDays (phpunit): one day on the business-hours calendar from 10:00 the working day before Koningsdag (27 April) skips it and lands on 28 April at 10:00.

- **GIVEN** a 24-hour resolution target begins on Tuesday 2026-04-26 at 10:00, and Koningsdag (April 27) is in the `nl-feestdagen-rijksoverheid` calendar
- **WHEN** the engine computes `dueAt` with `calendar: business-hours`
- **THEN** Koningsdag MUST be skipped, and the deadline MUST shift to Wednesday 2026-04-28 at 10:00

#### Scenario: 24x7 calendar ignores holidays and business hours
@e2e exclude covered by BusinessHoursCalculatorTest::test24x7IgnoresHolidaysAndTheWorkingWindow (phpunit): addDuration on the 24x7 calendar takes P1D from 2026-04-26 18:00 to exactly 2026-04-27 18:00 while Koningsdag is a holiday.

- **GIVEN** a target with `calendar: 24x7` and `duration: P1D`
- **WHEN** the engine computes `dueAt` starting at 2026-04-26 at 18:00
- **THEN** the deadline MUST be exactly 2026-04-27 at 18:00 (wall-clock, ignoring Koningsdag)

#### Scenario: Paused time does not count toward deadline
@e2e exclude covered by SlaEngineServiceTest::testABusinessHoursPauseExtendsTheDeadlineByThePausedHours (phpunit): a Monday 09:00 4-business-hour acknowledgement is due 13:00; a pause at 12:00 sets pausedAt 12:00; resuming at 14:00 clears pausedAt, adds 2 hours to totalPausedMs and moves dueAt to 15:00.

- **GIVEN** a request is opened on Monday 09:00 with a 4-business-hour acknowledgement target, `business-hours` calendar
- **WHEN** at 12:00 the status changes to `awaiting-customer` (in `pauseConditions`)
- **THEN** `slaStatus.pausedAt = 12:00`, and the timer is suspended
- **WHEN** at 14:00 the status changes back to `in-progress`
- **THEN** `totalPausedMs` MUST be updated by +2 hours; `dueAt` MUST be extended by 2 business hours: from 13:00 to 15:00
- (The 3 calendar hours (12:00-15:00 wall-clock) become 2 business hours because Friday 17:00+ is not business-hours)

#### Scenario: Tenant custom holiday override
@e2e exclude covered by BusinessHoursCalculatorTest::testATenantClosureShiftsTheDeadlinePastItsLastDay (phpunit): with the rijksoverheid calendar and a tenant closure 24 December to 1 January, a 4-hour deadline started 23 December 16:00 skips the 28th and lands Monday 4 January 12:00; ignoring the tenant closures fails it.

- **GIVEN** a tenant configures `holidayCalendar: nl-feestdagen-rijksoverheid` but adds a custom closure "bedrijfssluiting kerst" (Dec 24 – Jan 1)
- **WHEN** a deadline computation would fall on Dec 28 with `business-hours` calendar
- **THEN** Dec 28 MUST be skipped and the deadline shifted to the next business day after Jan 1

### Requirement: Pause and resume on status change

The engine MUST pause and resume the timer when the tracked object's status enters or leaves a value listed in the policy's `pauseConditions`.

`@e2e exclude` timer pause/resume runs inside the OpenRegister `ObjectUpdatedEvent` listener, which never fires for a tracked object (same gate as "Policy resolution at object creation"), and everything it mutates lives in the object's `slaStatus` envelope; the "no escalation while paused" guarantee is `SlaObjectUpdatedListener::applyEscalations()` returning early whenever `slaStatus.pausedAt` is set, i.e. the ABSENCE of a dispatch, which a browser cannot observe. Timer maths asserted by `tests/Unit/Service/SlaEngineServiceTest.php` (`testPauseResumeRoundtrip`, `testEvaluateTargetsFlipsStatus`, `testMarkTargetMet`).

#### Scenario: Timer paused on entering pause-condition status

- **GIVEN** a request with an active SLA timer and `pauseConditions: ["awaiting-customer", "on-hold"]`
- **WHEN** the request status changes to `awaiting-customer` via `ObjectUpdatedEvent`
- **THEN** `slaStatus.pausedAt` MUST be set to the current time
- AND `slaStatus.targets[*].dueAt` MUST NOT change (deadline stays the same)
- AND `slaStatus.lastEvaluatedAt` MUST be updated

@e2e exclude covered by SlaEngineServiceTest::testPausingStampsTheTimeAndKeepsTheDeadlines (phpunit): pausing sets pausedAt and lastEvaluatedAt to the pause time and leaves every target dueAt unchanged; the status change that triggers the pause is the listener's and is not part of this test

#### Scenario: Timer resumed and deadline extended

- **GIVEN** a request with `pausedAt: 12:00` (paused for 2 hours) and `totalPausedMs: 0`
- **WHEN** the status changes to `in-progress` at 14:00
- **THEN** `slaStatus.pausedAt` MUST be cleared
- AND `slaStatus.totalPausedMs` MUST be incremented by 7200000 (2 hours in ms)
- AND each `targets[*].dueAt` MUST be extended by 2 hours (or 2 business hours if `calendar: business-hours`)

@e2e exclude covered by SlaEngineServiceTest::testResumingAfterTwoHoursExtendsTheDeadlineByTwoHours (phpunit): resuming after a pause from 12:00 to 14:00 clears pausedAt, adds 7200000 to totalPausedMs and moves the 24x7 deadline from 17:00 to 19:00

#### Scenario: Partial pause counts only business-hours

- **GIVEN** a request paused Friday 16:00 and resumed Monday 10:00 (paused Friday 16:00-17:00 [1h], Sat-Sun [0h business], Mon 09:00-10:00 [1h]) = 2 business hours total
- **WHEN** the resume happens
- **THEN** the deadline extension MUST be 2 business hours, not 66 wall-clock hours

#### Scenario: No escalation firing while paused

- **GIVEN** a request is paused with a target due in 30 minutes
- **WHEN** time passes and the deadline is crossed while `pausedAt` is set
- **THEN** NO escalation MUST fire
- AND `slaStatus.targets[*].status` MUST remain `on-track` (paused means timer is frozen)

### Requirement: Escalation chain execution

When `consumedPercentage` crosses an escalation `triggerAt` threshold, the engine MUST notify the configured actor on the configured channel exactly once per level per object, and write an `sla_breach_event`. Channels `sms` and `whatsapp` MUST dispatch through the channel adapters (`SmsAdapter` / `WhatsAppAdapter`, transported via OpenRegister's `MessageDispatchProvider` leaf) and are supported for `notify: customer` — the breached object's linked client/contact is the recipient. For other notify roles, `sms`/`whatsapp` steps MUST record an `unsupported:{channel}:{role}` marker in `notifiedActors` without dispatching. Channels `email` and `webhook` remain delegated to their own capabilities and MUST record a `deferred:{channel}:{role}` marker until those land. Adapter dispatch MUST be resolved lazily (container), MUST never let a Throwable escape the sweep, and every outcome MUST be auditable through the `notifiedActors` marker vocabulary (`sent` = actor identifier, `consent-missing:`, `template-missing:`, `unsupported:`, `deferred:`, `failed:`, `unresolved:`).

**Feature tier**: V1 (sms/whatsapp escalation dispatch); MVP (notification channel, unchanged)

`@e2e exclude` escalation dispatch has no UI trigger — every step fires from the cron `SlaDeadlineSweepJob` or from the object-update listener, both outside a browser session — and the sms/whatsapp legs transport through vendor provider clients (Meta primary, BSP fallback) that CI does not provision (`.github/workflows/code-quality.yml` pins `additional-apps` to openregister only). Asserted by `tests/Unit/Service/SlaEngineDispatchTest.php` (`testSmsCustomerSent`, `testWhatsAppCustomerTemplateSent`, `testConsentMissingMarker`, `testTemplateMissingMarker`, `testUnsupportedRoleMarker`, `testEmailAndWebhookDeferred`, `testAdapterAbsentDegrades`, `testAdapterThrowableDegrades`, `testUnresolvedCustomer`) and `tests/Unit/Service/SlaEngineServiceTest.php` (`testEscalationIdempotent`, `testNoEscalationBelowTrigger`, `testMarkTargetMet`).

#### Scenario: Email sent to team-lead at 80% threshold

- **GIVEN** an SLA with escalation step: `triggerAt: 0.8`, `notify: team-lead`, `channel: email`
- **WHEN** a target's `consumedPercentage` reaches 0.80 or higher
- **THEN** an email MUST be sent to the team-lead (resolved via user lookup)
- AND `sla_breach_event` MUST be created with `escalationLevel: 1`, `breachedAt: now()`, `consumedPercentage: 0.80`, `notifiedActors: [team-lead-email]`

#### Scenario: Multiple escalation steps fire in order

- **GIVEN** an SLA with two escalation steps: step 1 at 0.8 (email), step 2 at 1.0 (notification)
- **WHEN** consumption reaches 80%
- **THEN** step 1 fires (email sent, event created with `escalationLevel: 1`)
- **WHEN** consumption later reaches 100%
- **THEN** step 2 fires (notification sent, new event created with `escalationLevel: 2`)
- AND step 1 MUST NOT fire again (idempotent per level)

#### Scenario: No escalation if resolved before threshold

- **GIVEN** an SLA with a target due in 4 hours
- **WHEN** the request is resolved within 2 hours (50% consumption)
- **THEN** no escalation MUST fire
- AND `slaStatus.targets[*].status` MUST be set to `met`
- AND `slaStatus.targets[*].metAt` MUST be populated with resolution timestamp

#### Scenario: Escalation to customer via WhatsApp

- **GIVEN** an SLA with escalation: `triggerAt: 1.5`, `notify: customer`, `channel: whatsapp`, `templateId: <approved messageTemplate>`
- AND the breached object links a client/contact with a phone number and an `opted-in` WhatsApp consent record
- **WHEN** breach percentage reaches 150%
- **THEN** the engine MUST load the linked contact and call `WhatsAppAdapter::send()` with the step's `templateId`
- AND the adapter MUST dispatch through the OpenRegister `MessageDispatchProvider` leaf and persist the outbound `message` row
- AND `sla_breach_event.notifiedActors` MUST include the contact identifier (never `deferred:`)
@e2e exclude covered by SlaEscalationGoldenTest::testGolden case 'whatsapp: template step' (phpunit): the engine loads the linked contact, calls WhatsAppAdapter::send with templateId tpl-9 and writes the breach event with notifiedActors ['contact-1']

#### Scenario: Escalation to customer via SMS

- **GIVEN** an SLA with escalation: `triggerAt: 1.0`, `notify: customer`, `channel: sms`
- AND the breached object links a contact with a phone number and no `opted-out` SMS consent record
- **WHEN** the threshold is crossed
- **THEN** the engine MUST call `SmsAdapter::send()` with the policy's rendered breach message
- AND the outbound `message` row MUST be persisted and `notifiedActors` MUST include the contact identifier
@e2e exclude covered by SlaEscalationGoldenTest::testGolden case 'sms: sent to the linked contact' (phpunit): SmsAdapter::send gets the contact and the policy's rendered breach message, and the breach event carries notifiedActors ['contact-1']

#### Scenario: WhatsApp escalation without consent fails closed

- **GIVEN** an SLA whatsapp escalation step for `notify: customer`
- AND the linked contact has no `opted-in` WhatsApp consent record
- **WHEN** the threshold is crossed
- **THEN** no message MUST be dispatched
- AND `notifiedActors` MUST include `consent-missing:whatsapp`
- AND the breach event MUST still be written (audit is never skipped)
@e2e exclude covered by SlaEscalationGoldenTest::testGolden case 'whatsapp: template, no consent' (phpunit) and WhatsAppAdapterSendGoldenTest case 'consent refused' (phpunit): the adapter answers consentMissing without calling any provider, notifiedActors is ['consent-missing:whatsapp'] and the breach event is still saved

#### Scenario: WhatsApp escalation without a template fails closed

- **GIVEN** an SLA whatsapp escalation step with no `templateId` and no open 24h session window for the contact
- **WHEN** the threshold is crossed
- **THEN** no message MUST be dispatched
- AND `notifiedActors` MUST include `template-missing:whatsapp`
@e2e exclude covered by SlaEscalationGoldenTest::testGolden case 'whatsapp: no template, out of window' (phpunit): only isWithinSessionWindow is asked, send is never called, notifiedActors is ['template-missing:whatsapp']

#### Scenario: SMS escalation to a non-customer role is unsupported

- **GIVEN** an SLA with escalation: `notify: team-lead`, `channel: sms`
- **WHEN** the threshold is crossed
- **THEN** no message MUST be dispatched
- AND `notifiedActors` MUST include `unsupported:sms:team-lead`
@e2e exclude covered by SlaEscalationGoldenTest::testGolden case 'sms: not for a team lead' (phpunit): no adapter is resolved or called, notifiedActors is ['unsupported:sms:team-lead']

#### Scenario: Webhook escalation dispatch

- **GIVEN** an SLA with escalation: `notify: webhook`, `channel: webhook`
- **WHEN** threshold is crossed
- **THEN** the engine MUST record `deferred:webhook:webhook` in `notifiedActors` (webhook dispatch is delegated to the OR `WebhookService` integration owned by its own capability; when that lands, `WebhookService::dispatchEvent()` MUST be called with the `sla_breach_event` as CloudEvents payload, event type `nl.conduction.sla.breach`, webhook URL configurable per policy)

`@e2e exclude` backend escalation dispatch — SLA sweeps have no UI trigger; asserted by PHPUnit (`SlaEngineService` dispatch tests with adapter mocks + marker-vocabulary assertions) and the Newman/mock-source contract ring per `outbound-messaging` REQ-OM-006.

### Requirement: Per-customer SLA tier override

Administrators MUST be able to attach an SLA tier (`bronze` … `platinum`) to a customer organisation or to a specific contract, and the engine MUST honour the most-specific scope.


#### Scenario: Contract-level tier overrides organisation-level

- **GIVEN** organisation X has `slaTier: silver` and contract Y (child of X) has `slaTier: gold`
- **WHEN** a request is created against contract Y
- **THEN** policy resolution MUST prefer policies matching `customerTier: gold` over `silverCustom`
- AND the gold-tier SLA targets MUST apply

#### Scenario: Missing tier defaults to bronze
@e2e exclude covered by SlaPolicyQueryTest::testAnUntieredCustomerIsBronze (phpunit): a customer without slaTier matches a bronze policy and not a gold one, without an error.

- **GIVEN** a customer organisation has no `slaTier` attribute
- **WHEN** a request is created
- **THEN** the engine MUST treat the customer as `bronze` for policy matching
- AND no error MUST be thrown

#### Scenario: Tier change only affects new objects
@e2e exclude covered by InitSlaStatusGoldenTest::testATrackedRequestKeepsItsPolicyWhenTheTierChanges (phpunit): a request that already has a slaStatus policy is not resolved again when its tier is gold, and only a request without one is resolved and initialised

- **GIVEN** a customer has `slaTier: bronze` and 3 active requests bound to bronze policies
- **WHEN** an administrator changes the customer to `slaTier: gold`
- **THEN** the 3 existing requests MUST retain their bronze policies and deadlines
- AND any new requests for the customer MUST use gold policies

### Requirement: Attainment reporting

The engine MUST expose an aggregation endpoint that returns SLA attainment percentages broken down by policy, customer, customer-tier, assignee-team, and time-bucket (day, week, month, quarter).

#### Scenario: Quarterly attainment with breach breakdown

- **GIVEN** 100 requests closed in Q2 2026 under a given policy, of which 92 met all targets and 8 breached at least one
- **WHEN** the report is requested for `GET /api/sla/attainment?policy=<uuid>&bucket=quarter&quarter=2026-Q2`
- **THEN** the response MUST include:
  ```json
  {
    "attainment": 0.92,
    "total": 100,
    "met": 92,
    "breached": 8,
    "details": {
      "byTarget": {
        "acknowledgement": { "attainment": 0.95, "breached": 5 },
        "resolution": { "attainment": 0.88, "breached": 12 }
      }
    }
  }
  ```

#### Scenario: Per-target accounting

- **GIVEN** a request met its `acknowledgement` target (0.9 consumption) but breached `resolution` (1.2 consumption)
- **WHEN** the request is included in attainment reporting
- **THEN** the request MUST count as met (1.0) for acknowledgement attainment
- AND as breached (1.0 fail) for resolution attainment
- (Separate per-target accounting, not all-or-nothing at the request level)

#### Scenario: In-flight vs. closed breach distinction

- **GIVEN** a request past its resolution deadline but still open, and another request resolved after its deadline
- **WHEN** the report is requested
- **THEN** the in-flight request MUST appear in bucket `in-flight-breached`
- AND the closed request MUST appear in bucket `closed-breached`
- (Operators need to act now on in-flight; historical metrics on closed)

#### Scenario: Breakdown by customer tier

- **GIVEN** report request: `GET /api/sla/attainment?groupBy=customerTier&bucket=month`
- **WHEN** the report is computed
- **THEN** the response MUST show separate attainment percentages per tier: bronze, silver, gold, platinum
- AND a row for untiered/default customers

#### Scenario: Breakdown by assignee team

- **GIVEN** report request: `GET /api/sla/attainment?groupBy=team&bucket=week`
- **WHEN** the report is computed
- **THEN** the response MUST show attainment per team assignment at object creation time
- AND teams with zero closed objects in the period MUST be omitted

### Requirement: OpenRegister event integration

The engine MUST register as a listener for `object.created`, `object.updated`, and `object.deleted` events on schemas whitelisted in the policy's `appliesTo`, and MUST NOT poll.

`@e2e exclude` listener wiring and its fail-soft guarantee: both listeners are registered in `lib/AppInfo/Application.php` and, since pipelinq#2051, track `ticket` objects of `ticketType` request and complaint; pause on `awaiting_customer` and resume on `in_progress` are asserted by `tests/Unit/Listener/SlaObjectUpdatedListenerTest.php` (`testATicketPausesOnAwaitingCustomerAndResumesOnInProgress`). The non-blocking guarantee is additionally a fault-injection path (the listener must throw), which no browser interaction can induce. Envelope maths asserted by `tests/Unit/Service/SlaEngineServiceTest.php` (`testInitialiseStatusAddsTargets`, `testEvaluateTargetsFlipsStatus`, `testMarkTargetMet`).

#### Scenario: SLA initialized on request creation

- **GIVEN** a `request` object is created via the OpenRegister API
- **WHEN** `ObjectCreatedEvent` fires
- **THEN** the SLA engine listener MUST execute before the API response returns (synchronous)
- AND `slaStatus` with resolved policy and targets MUST be populated
- AND the request save MUST include the embedded `slaStatus`

#### Scenario: Policy not recomputed on object update

- **GIVEN** a `request` object is updated and its `status` field changes
- **WHEN** `ObjectUpdatedEvent` fires
- **THEN** the engine MUST re-evaluate `pauseConditions` and `targets[*].status`
- AND the engine MUST NOT recompute the originally chosen policy
- (Policy is immutable per object; only status/deadline math can change)

#### Scenario: Listener failure does not block object save

- **GIVEN** the SLA engine listener throws an exception (e.g., policy lookup fails)
- **WHEN** an object is created or updated
- **THEN** the underlying object save MUST succeed (listener failure is non-blocking)
- AND the exception MUST be logged
- AND a follow-up scheduled job (`SlaDeadlineSweepJob`) MUST reconcile the object on the next run

### Requirement: Scheduled deadline sweep

A background job MUST run at most every 5 minutes (configurable, min 1, max 30) to detect deadline crossings that did not coincide with an object event (i.e. nothing happened, the clock just ran out).

`@e2e exclude` background cron path — `SlaDeadlineSweepJob` is registered as a `<job>` in `appinfo/info.xml` and has no HTTP route or UI trigger, so a Playwright run never executes it, and the reference-sizing scenario is a 10,000-object load benchmark on 2-vCPU hardware rather than a browser assertion. Escalation idempotency on re-run asserted by `tests/Unit/Service/SlaEngineServiceTest.php` (`testEscalationIdempotent`); target-status transitions by `testEvaluateTargetsFlipsStatus`.

#### Scenario: Breach detected on silent deadline crossing

- **GIVEN** a request was opened 4 hours ago with a 4-business-hour acknowledgement target and no events have fired since
- **WHEN** the sweep job runs (and no object update event occurred in the interim)
- **THEN** the breach MUST be detected
- AND the escalation MUST fire
- AND `slaStatus.targets[*].status` MUST be updated to `breached`
- AND `sla_breach_event` MUST be created with `breachedAt` reflecting the true crossing time (when deadline was reached), not the detection time

#### Scenario: Sweep job resumes after maintenance pause

- **GIVEN** the sweep job is paused for 30 minutes
- **WHEN** the job resumes and detects 50 objects whose deadlines crossed during the pause
- **THEN** each deadline crossing MUST trigger an escalation with `breachedAt` reflecting the true crossing time
- (Timing accuracy, not detection time accuracy)

#### Scenario: Sweep job performance on reference sizing

- **GIVEN** 10,000 in-flight SLA objects (status = `on-track` or `at-risk`)
- **WHEN** the sweep job runs on a reference 2-vCPU / 4 GB MKB instance
- **THEN** the job MUST complete in <60 seconds
- AND queries MUST be batched (e.g., 100 objects per query, 100 update batches)
- (Acceptable async job — does not block user interactions)

#### Scenario: Idempotent escalation on re-run

- **GIVEN** an object's deadline was crossed and escalation was already fired by an earlier sweep run
- **WHEN** the job runs again and re-evaluates the same object
- **THEN** the escalation MUST NOT fire again (already at `escalationLevel: N`)
- (No duplicate breach events)
@e2e exclude covered by SlaEngineServiceTest::testEscalationIdempotent (phpunit): a second executeEscalations with alreadyFired 1 keeps level 1 and returns no new breach event ids

### Requirement: Audit trail of policy changes

Every change to an `sla_policy` (create, update, deactivate, target-edit) MUST be recorded with actor, timestamp, before/after diff, and a free-text justification field. The engine MUST refuse to save a policy edit without justification.

#### Scenario: Justification required for policy save

- **GIVEN** an administrator edits a policy to tighten the resolution target from `P3W` to `P1W`
- **WHEN** they attempt to save without entering a `justification` field
- **THEN** the API MUST return HTTP 400 with error: `justificationRequired: "Justification is required to modify SLA policies"`
- AND the policy MUST NOT be persisted

#### Scenario: Audit trail records policy edit

- **GIVEN** the same policy edit is saved with justification: "klant-eis nieuw contract Q3"
- **WHEN** the policy is read later via detail view or audit endpoint
- **THEN** an audit-trail entry MUST be retrievable showing:
  - Actor: user ID of the administrator
  - Timestamp: when the edit was saved
  - Before: original `targets[*].duration` array
  - After: updated `targets[*].duration` array
  - Justification: "klant-eis nieuw contract Q3"

`@e2e exclude` the audit entry is emitted only to the PSR logger by `SlaPolicyController::auditLog()`; `appinfo/routes.php` exposes no audit read route for SLA policies (the only two are `slaPolicy#create` and `slaPolicy#update`), so there is nothing for a browser to read back. The justification gate that guards this write IS asserted end to end in `tests/e2e/spec-coverage/sla-engine-and-escalation.spec.ts`.

#### Scenario: In-flight requests retain original deadlines
@e2e exclude covered by tests/Unit/Service/SlaEngineServiceTest.php::testAnInFlightRequestKeepsItsOriginalDeadlineWhenThePolicyIsEdited (phpunit): a request created under `P3W` keeps its `dueAt` and its `P3W` target when it is evaluated against the policy edited to `P1W`, while a request created after the edit gets the one-week deadline; the justification gate on the save is covered by SlaPolicyChangeTest

`@e2e exclude` covered by tests/Unit/Service/SlaEngineInFlightDeadlinesTest.php::testAnEditedPolicyDoesNotRecomputeCapturedDeadlines (phpunit): a target captured from a P3W resolution, evaluated against the policy as edited to P1W, keeps its `dueAt`, duration and start; only its consumed share and status are brought up to date, and no deadline is computed again.

- **GIVEN** an in-flight request bound to a policy with `resolution: P3W`, and the policy is edited to `resolution: P1W`
- **WHEN** the policy is saved with justification
- **THEN** the in-flight request MUST keep its originally captured deadlines (computed from old `P3W` target)
- AND its `slaStatus.targets[*].dueAt` MUST NOT be retroactively recomputed
- (Policy immutability: the binding is the snapshot at object creation time)


### Requirement: An admin keeps the closing days on the admin page

The admin page's Algemeen tab SHALL show a Feestdagenkalender section (board PqAdmin) with the instance's default holiday calendar (`sla_default_holiday_calendar`: the Dutch national calendar or none), the holidays and closing days of the coming twelve months, each marked national or own, and a way to add and remove own closing days. An own closing day SHALL be stored in `sla_tenant_holiday_overrides` under the key `*`, and every holiday calendar except `none` SHALL skip it, as it skips the weekend. A national holiday SHALL NOT be removable there. The list SHALL be read from `GET /api/settings/holidays`, which only an admin of the app may call.

#### Scenario: An own closing day is skipped by every calendar
@e2e exclude covered by HolidayCalendarServiceTest::testAnOwnClosingDayAppliesToEveryCalendarButNone (phpunit): the own closing day 14 May 2027 is a holiday for the NL, the BE and the combined calendar, not for none, and the day before is not one; ignoring the tenant overrides fails it.
- **GIVEN** an admin adds the closing day "Zuiddrechtse Dag" on 14 May 2027
- **WHEN** a deadline under a policy with `holidayCalendar: nl-feestdagen-rijksoverheid` or `be-feestdagen` would fall on that day
- **THEN** the day MUST be skipped
- **AND** a policy with `holidayCalendar: none` MUST NOT skip it

#### Scenario: The coming days are listed with their kind
- **GIVEN** the default calendar is the Dutch national calendar and one own closing day is set
- **WHEN** the admin opens the Algemeen tab
- **THEN** the section MUST list the coming twelve months' national holidays by name, marked national, and the own day, marked own, in date order
- **AND** only the own day MUST offer Verwijderen
@e2e exclude covered by HolidayListingTest::testTheComingYearInDateOrder (phpunit) and tests/vitest/holidayCalendarSettings.spec.js 'lists the coming days with their kind; only an own day can be removed' (vitest): the coming twelve months come back in date order; the section lists Koningsdag as national and Zuiddrechtse Dag as own closing day, and only the own day has Remove

#### Scenario: Choosing no national calendar
@e2e exclude covered by HolidayListingTest::testNoNationalCalendarListsOnlyOwnDays (phpunit): with sla_default_holiday_calendar none the listing reports calendar none and only the tenant's own closing day.
- **WHEN** the admin sets Nationale kalender to Geen
- **THEN** `sla_default_holiday_calendar` MUST be `none` and the list MUST show only the own closing days

### Requirement: A policy keeps the history of its changes

Every create or update of an SLA policy through `POST /api/sla/policies` or `PUT /api/sla/policies/{id}` SHALL append one entry to the policy's `history` property: `at` (ISO 8601), `actor` (user id), `actorName` (display name), `justification` and `changes`, a list of what changed: the name (`field: name`), each target duration by its kind (`field: <kind>`, with `from` and `to`), and each escalation step added or removed (`field: escalation`, with `to` or `from` the step's notify and triggerAt). The server SHALL write the entry; a `history` the client sends SHALL NOT be stored. The policy's `justification` keeps the reason of the latest save, as before. Only the newest 50 entries SHALL be kept.

#### Scenario: An update records what changed and why
@e2e exclude covered by SlaPolicyChangeTest::testASaveAppendsOneServerEntryAndIgnoresAClientHistory (phpunit): saving PT40H -> PT32H with justification 'Nieuwe servicenormen' as Anouk Bakker adds a newest entry with actor, display name, justification and {resolution, PT40H, PT32H}.
- **GIVEN** policy "Standaard" has a resolution target of `PT40H`
- **WHEN** Anouk Bakker saves it with a resolution target of `PT32H` and justification "Nieuwe servicenormen"
- **THEN** the saved policy's newest history entry MUST hold actor and display name of Anouk Bakker, the justification, and the change `{field: resolution, from: PT40H, to: PT32H}`

#### Scenario: A client cannot write the history
@e2e exclude covered by SlaPolicyChangeTest::testASaveAppendsOneServerEntryAndIgnoresAClientHistory (phpunit): a history list in the payload is dropped; the stored history is the previous one plus the one server-written entry.
- **WHEN** a save request carries its own `history` list
- **THEN** the saved history MUST be the previous history plus the one entry the server wrote

### Requirement: An admin keeps the SLA policies on the admin page

The admin page's Algemeen tab SHALL show an SLA-beleid section (board PqAdmin), between Schattingsschalen and Feestdagenkalender, listing the active policies with name, reaction time (the first-response target, else the acknowledgement target), resolution time and escalation chain in words: a duration under a business-hours calendar in working hours or days, otherwise in hours, days or weeks; an escalation step as who is told and at which share of the target ("teamleider bij 80%"). Bewerken SHALL open a form for the reaction and resolution time that names the change before it is saved ("Je wijzigt Standaard: oplossing van 40 naar 32 werkuren.") and SHALL NOT save without a reason ("Een reden is verplicht om het SLA-beleid te wijzigen"). The section SHALL list the history of all policies below the table, newest first, as date, who, policy and change, and the reason.

#### Scenario: The policies are listed in words
@e2e exclude covered by tests/vitest/slaPolicySettings.spec.js 'lists the active policies in words, by priority' (vitest): the mounted SlaPolicySettings row for Urgent reads Urgent, 1 working hour, 8 working hours, team lead at 50%, manager at 80% (nl through the catalogue)
- **GIVEN** policy "Urgent" has a first-response target `PT1H` and a resolution target `PT8H` on business hours, and escalation steps team-lead at 0.5 and manager at 0.8
- **WHEN** the admin opens the Algemeen tab
- **THEN** the row MUST read Urgent, 1 werkuur, 8 werkuren, teamleider bij 50%, manager bij 80%

#### Scenario: A reason is required to save
@e2e exclude covered by tests/vitest/slaPolicySettings.spec.js 'names the change and refuses to save without a reason' (vitest): changing Standaard's resolution 40 to 32 and saving without a reason sends no PUT and shows 'A reason is required to change the SLA policy' (nl 'Een reden is verplicht om het SLA-beleid te wijzigen')
- **GIVEN** the admin changed the resolution time of "Standaard" from 40 to 32 hours
- **WHEN** they press Opslaan without a reason
- **THEN** nothing MUST be sent and the form MUST say "Een reden is verplicht om het SLA-beleid te wijzigen"

#### Scenario: A saved change shows in the history
@e2e exclude covered in part by tests/Unit/Service/Sla/SlaPolicyHistoryTest.php::testAppendAddsOneEntryAfterTheStoredHistory and ::testAChangedTargetIsNamedByItsKind (phpunit): saving a policy change with a reason appends one entry with the date, the admin's uid and name, the reason and the changed target (resolution from PT40H to PT32H) after the stored ones. Not asserted: that the history panel lists the newest first and renders the change as "Standaard: oplossing van 40 naar 32 werkuren"
- **WHEN** the admin saves the change with a reason
- **THEN** the history MUST show, first, today's date, the admin's name, "Standaard: oplossing van 40 naar 32 werkuren" and the reason

### Requirement: Holiday calendar pluggability

The set of recognised holiday calendars MUST be configurable without code change, sourced from a JSON file shipped per locale and overridable per-tenant via OpenRegister.


#### Scenario: Composite calendar (NL + BE)
@e2e exclude covered by HolidayCalendarServiceTest::testCompositeCalendarUnion (phpunit): with nl-feestdagen-rijksoverheid,be-feestdagen the Belgian national day 21 July counts as a holiday, so the calendars are combined as a union.

- **GIVEN** a tenant operates in both NL and BE and configures `holidayCalendar: "nl-feestdagen-rijksoverheid,be-feestdagen"`
- **WHEN** the engine computes a deadline
- **THEN** the union of both calendars MUST be excluded from the deadline
- (No double-counting; OR logic, not AND)

#### Scenario: Custom year-round Bevrijdingsdag
@e2e exclude covered by HolidayCalendarServiceTest::testLustrumTenantOverride (phpunit): with the tenant's sla_bevrijdingsdag_yearly setting on, 5 May 2026 (not a lustrum year) is a holiday of nl-feestdagen-rijksoverheid; testBevrijdingsdagLustrum shows it is not without the override.

- **GIVEN** a tenant overrides the Bevrijdingsdag rule (normally only in lustrum years) to be observed every year
- **WHEN** the deadline computation runs in a non-lustrum year
- **THEN** May 5 MUST still be skipped
- AND the custom override MUST be stored in the tenant's holiday-calendar configuration

#### Scenario: Tenant closure date range
@e2e exclude covered by BusinessHoursCalculatorTest::testATenantClosureShiftsTheDeadlinePastItsLastDay (phpunit): a tenant closure 'bedrijfssluiting kerst' from 24 December to 1 January skips every day in it, so a business-hours deadline that would fall inside the range lands on the first business day after it (Monday 4 January 2027, since 2 January is a Saturday)

- **GIVEN** a tenant defines a private closure range: "bedrijfssluiting kerst" from Dec 24 to Jan 1
- **WHEN** a deadline computation would fall inside that range
- **THEN** the deadline MUST shift to the next business day after the range ends (Jan 2)

---


---

### Requirement: New request names the term the kind gets (REQ-RTN-001)

The system MUST answer `GET /api/sla/term?type=<kind>` for CRM staff with the SLA policy a new ticket of that kind would match now and the due instant of its answer target (resolution, else first response, else acknowledgement), computed as the engine computes a new ticket's deadlines, or `term: null` when the kind is not tracked by policy or no policy matches. New request MUST show that term in words under the form, with working days on a business calendar and the due day, and MUST read it again when the kind changes. Without a term, New request MUST keep its general sentence.

#### Scenario: New request names a request's term

- **GIVEN** an active SLA policy for requests whose resolution target is two business days
- **WHEN** an agent opens New request with the kind Request
- **THEN** the note under the form says the request is answered within 2 working days and names the due day

#### Scenario: A kind without a policy term

- **WHEN** the agent switches the kind to Complaint
- **THEN** the note says in general that the deadline follows from the kind of ticket and its service level
