---
status: done
---

# appointment-booking Specification

## Purpose
Provides end-to-end appointment booking with services, resources, and availability computation, plus a public self-service portal where customers book, reschedule, and cancel without logging in. Handles deposits, reminders, no-show tracking, walk-in queues, and bi-directional calendar sync, with confirmation emails, AVG-compliant retention, and admin management of services and bookings.

## Requirements

### Requirement: REQ-APT-001 Service Entity Schema

@e2e exclude register-schema persistence invariants — "the Service MUST be queryable" and "the multiStep array MUST be persisted" are stored-shape assertions about OpenRegister, with no browser surface that reveals the stored shape; asserted by tests/Integration/AppointmentBookingRegisterTest.php (testNamedServiceSeedsAreResolvable, testMultiStepServiceSeedRoundTrip).

The system MUST support Service entities with configurable duration, pricing,
skills, multi-step composition, and booking policies.

**Feature tier**: V1

#### Scenario: Service with simple duration

- **GIVEN** a Service is created with `name: "Locatiebezoek"`, `durationMinutes: 30`, `price: 25.00`, `bookableOnline: true`
- **WHEN** the Service is saved in OpenRegister
- **THEN** the Service MUST be queryable and usable in availability computations

#### Scenario: Multi-step service with skill requirements

- **GIVEN** a Service is created with `multiStep: [{45m, color-certified}, {gap, allowGap: true}, {15m, any-stylist}]` and `requiredSkills: ["color-certified"]`
- **WHEN** the Service is saved
- **THEN** the multiStep array MUST be persisted with each step's `durationMinutes`, `skillRequired`, `resourceType`, and `allowGap`

### Requirement: REQ-APT-002 Resource Entity Schema

@e2e exclude register-schema persistence invariants — both scenarios assert that a stored array (workingHours / vacations) round-trips in OpenRegister, which no UI renders; the same arrays are exercised at unit level by tests/Unit/Service/AvailabilityServiceTest.php (testComputeAvailabilityReturnsFreeSlotsWhenResourceIsAvailable, testComputeAvailabilityExcludesVacationDates).

The system MUST support Resource entities (staff, room, equipment) with working
hours, vacations, skills, and optional calendar sync.

**Feature tier**: V1

#### Scenario: Staff resource with working hours

- **GIVEN** a Resource is created with `type: "staff"`, `name: "Sarah"`, `workingHours: [{day: monday, openTime: 09:00, closeTime: 17:30}, ...]`
- **WHEN** the Resource is saved
- **THEN** the workingHours array MUST be persisted and queryable per weekday

#### Scenario: Resource with vacation blocks

- **GIVEN** a Resource has `vacations: [{startDate: 2026-06-01, endDate: 2026-06-15}]`
- **WHEN** the Resource is saved
- **THEN** the vacations array MUST be persisted with its date ranges

### Requirement: REQ-APT-016 AvailabilityCache Schema


The system MUST declare a read-only AvailabilityCache schema of free slots per
resource per date for sub-second queries.

**Feature tier**: V1

#### Scenario: AvailabilityCache schema is registered
@e2e exclude covered by AvailabilityCacheSchemaTest::testTheCacheSchemaCarriesResourceDateBlocksAndTimestamps (phpunit): the register as the import composes it holds the availabilityCache schema with resourceId, date, freeBlocks (startTime, endTime, durationMinutes, bookable), generatedAt and expiresAt; it is internal and not user queryable.

- **GIVEN** the pipelinq register manifest is loaded
- **WHEN** schemas materialise
- **THEN** an `availabilityCache` schema MUST exist with fields `resourceId`, `date`, `freeBlocks` (array of `{startTime, endTime, durationMinutes, bookable}`), `generatedAt`, and `expiresAt`

#### Scenario: Seed objects are queryable
@e2e exclude covered by AppointmentBookingRegisterTest::testNamedServiceSeedsAreResolvable (phpunit): the four seed services service-haircut-simple, service-color-and-cut, service-oil-change-standard and service-consultation-tax are found by slug in the merged seed objects, each with a name and EUR prices.

- **GIVEN** the register seed data is imported
- **WHEN** `ObjectService::findObjects('pipelinq', 'service', [])` is called
- **THEN** the four seed Services (service-haircut-simple, service-color-and-cut, service-oil-change-standard, service-consultation-tax) MUST be returned

### Requirement: REQ-APT-003 Availability Computation

@e2e exclude pure slot-arithmetic invariant in AvailabilityService — the exact set of 15-minute-aligned start times and the buffer expansion are computed server-side and never exposed as a list a browser can enumerate; asserted by tests/Unit/Service/AvailabilityServiceTest.php (testComputeAvailabilityExcludesBookedTimes, testAlignToSlotsReturnsFifteenMinuteAlignedBoundaries, testBuffersAreAppliedAroundBookings).

The system MUST compute available 15-minute-aligned slots per resource per date by
intersecting working hours, vacations, booked times, and calendar-synced blocks.

**Feature tier**: V1

#### Scenario: Slots computed from working hours and existing bookings
@e2e exclude covered by AvailabilityServiceTest::testComputeAvailabilityExcludesBookedTimes (phpunit): A 09:00-17:30 resource with a 10:00-10:30 booking offers 09:00 and 10:30 for 45 minutes but not 09:45, 10:00 or 10:15.

- **GIVEN** a Resource works 09:00-17:30 and has a 30-minute booking 10:00-10:30
- **WHEN** availability is computed for that date with a 45-minute Service
- **THEN** a slot at 09:00-09:45 MUST be available, a slot at 10:30-11:15 MUST be available, and no slot at 09:45-10:30 (overlaps booking)

#### Scenario: Slots are 15-minute-aligned

- **GIVEN** a Resource is available 09:00-12:00 and a Service needs 45 minutes
- **WHEN** availability is computed
- **THEN** available start times MUST be `09:00, 09:15, 09:30, 09:45, 10:00, 10:15, 10:30, 10:45, 11:15` (only 15-minute boundaries where the full 45 minutes fit)

#### Scenario: Buffers are applied
@e2e exclude covered by AvailabilityServiceTest::testBuffersAreAppliedAroundBookings (phpunit): With 10/5-minute buffers a 09:30-10:00 booking blocks every 30-minute start from 09:00 to 10:00 and frees 10:15 onwards.

- **GIVEN** a Service has `bufferBeforeMinutes: 10, bufferAfterMinutes: 5`, requires 30 minutes, and a Resource is available 09:00-12:00
- **WHEN** availability is computed
- **THEN** a booking from 09:30-10:00 MUST actually block 09:20-10:05

### Requirement: REQ-APT-016 AvailabilityCache Behaviour

@e2e exclude cache-layer behaviour — the cache record, its expiresAt stamp and the stale-but-usable read path are internal to AvailabilityService and produce no distinguishable browser output; asserted by tests/Unit/Service/AvailabilityServiceTest.php (testGetOrComputeCachePersistsOnMiss, testGetOrComputeCacheReturnsFreshEntry, testGetOrComputeCacheReturnsStaleEntryFlagged).

The system MUST maintain a read-only cache of free slots per resource per date,
regenerated on changes and expiring after 24 hours.

**Feature tier**: V1

#### Scenario: Cache is populated from availability computation
@e2e exclude covered by AvailabilityServiceTest::testTheStoredCacheRecordHoldsTheFreeBlocksAndExpiresAfter24Hours (phpunit): computing resource res-sarah on 2026-06-01 saves one cache record with the day's freeBlocks and an expiresAt 86400 seconds after generatedAt.

- **GIVEN** availability is computed for resource X on date Y
- **WHEN** the computation completes
- **THEN** an AvailabilityCache record MUST be stored with `freeBlocks` and `expiresAt: now + 24h`

#### Scenario: Stale cache is still usable until refreshed

- **GIVEN** an AvailabilityCache entry exists but is older than 24 hours
- **WHEN** availability is queried for that date
- **THEN** the stale cache MUST still be returned, but the next change event MUST trigger a refresh

### Requirement: REQ-APT-004 Skill-Based Routing

@e2e exclude service-layer eligibility computation — "eligible resources are computed" has no UI that lists them (the admin Resources index is unfiltered by service), so the invariant is only observable at the service boundary; asserted by tests/Unit/Service/EligibilityServiceTest.php (testEligibleResourcesExcludesUncertifiedForSkillRequiredService, testResourceWithNoSkillsIsEligibleForNoSkillService, testMultiStepServiceAppliesStepSpecificSkillFilters).

The system MUST query skill-routing to determine which Resources are eligible for a
Service, then intersect with availability.

**Feature tier**: V1

#### Scenario: Service requires skill, only eligible resources shown
@e2e exclude covered by EligibilityServiceTest::testEligibleResourcesExcludesUncertifiedForSkillRequiredService (phpunit): A color-certified service returns exactly the two certified stylists and never the uncertified one.

- **GIVEN** a Service requires `requiredSkills: ["color-certified"]` and the tenant has three stylists (two with that skill, one without)
- **WHEN** eligible resources are computed for that Service
- **THEN** the result MUST only include the two certified stylists, never the uncertified one

#### Scenario: Resource with no skills is eligible for no-skill services
@e2e exclude covered by EligibilityServiceTest::testResourceWithNoSkillsIsEligibleForNoSkillService (phpunit): A service without required skills returns the skill-less resource as eligible.

- **GIVEN** a Service has empty `requiredSkills` and a Resource has no skills
- **WHEN** eligibility is computed
- **THEN** the Resource MUST be eligible

#### Scenario: Multi-step service with varying skill requirements
@e2e exclude covered by EligibilityServiceTest::testMultiStepServiceAppliesStepSpecificSkillFilters (phpunit): Step 1 lists only certified stylists, the gap step lists no resource, and step 3 accepts all three stylists.

- **GIVEN** a Service has `multiStep: [{step 1, color-certified}, {step 2, gap}, {step 3, any-stylist}]`
- **WHEN** eligibility is computed per step
- **THEN** step 1 MUST use only color-certified resources, the gap step MUST require no resource, and step 3 MUST accept any stylist

### Requirement: REQ-APT-008 Reschedule via Signed Link


The system MUST allow rescheduling an appointment by marking the original Booking as
rescheduled and creating a new Booking, preserving the audit trail.

**Feature tier**: V1

#### Scenario: Customer reschedules to new time
@e2e exclude covered by BookingServiceTest::testRescheduleBookingPreservesOriginalAndCreatesNew (phpunit): the original becomes rescheduled (history kept), a new booking carries previousBookingId and the new time.

- **GIVEN** a Booking is rescheduled to a new date/time
- **WHEN** the reschedule completes
- **THEN** the original Booking MUST transition to `status: "rescheduled"`, a new Booking MUST be created for the new time with `previousBookingId` pointing at the original, and the old time slot MUST be freed

#### Scenario: Rescheduled booking inherits customer and service
@e2e exclude covered by BookingServiceTest::testRescheduleBookingPreservesOriginalAndCreatesNew (phpunit): The new booking is saved with the original customerId and serviceId and the new startAt.

- **GIVEN** the new Booking is created during reschedule
- **WHEN** it is saved
- **THEN** it MUST have the same `customerId` and `serviceId` as the original, but a new `startAt`/`endAt` and `resourceAssignments`

### Requirement: REQ-APT-009 Cancellation with Policy Enforcement


The system MUST enforce configurable cancellation policies: free-until-N-hours-before,
always-charge, or no-charge. Late cancellations trigger optional payment charges.

**Feature tier**: V1

#### Scenario: Free cancellation within policy window
@e2e exclude covered by BookingServiceTest::testCancelBookingFreePolicyDoesNotChargeWithinWindow (phpunit): a booking 48 hours out under the free policy becomes cancelled-by-customer and queues no charge.

- **GIVEN** a Service with `cancellationPolicy: "free-until-24-hours-before"` and a Booking starting in 48 hours
- **WHEN** the booking is cancelled
- **THEN** the Booking MUST transition to `cancelled-by-customer` and NO charge MUST be applied

#### Scenario: Late cancellation triggers charge
@e2e exclude covered by BookingServiceTest::testCancelBookingTriggersChargeWhenInsidePolicyWindow (phpunit): a booking 18 hours out with price 50.00 queues one 50.0 charge for that booking.

- **GIVEN** a Service with `cancellationPolicy: "free-until-24-hours-before"`, `price: 50.00`, and a Booking starting in 18 hours
- **WHEN** the booking is cancelled
- **THEN** a 50 EUR charge MUST be queued (via the payment seam, member 08)

#### Scenario: Staff can cancel anytime
@e2e exclude covered by BookingServiceTest::testStaffCancellationSkipsChargeRegardlessOfPolicy (phpunit): A staff cancellation one hour before start saves cancelled-by-business and queues no charge.

- **GIVEN** a confirmed Booking
- **WHEN** a staff member cancels it
- **THEN** the Booking MUST transition to `cancelled-by-business` without a charge, regardless of policy

### Requirement: REQ-APT-011 No-Show Tracking

@e2e exclude the no-show action is one of the TIME-WINDOW-gated admin actions in BookingDetailSection and only appears for a booking whose start is in the past; the register seed's two bookings are fixed at 2026-05/2026-06 and the assertion is about the customer's incremented counter, which no page renders; asserted by tests/Unit/Service/BookingServiceTest.php (testMarkNoShowIncrementsCustomerNoShowCount).

The system MUST track no-shows and increment customer lifetime no-show count.

**Feature tier**: V1

#### Scenario: Staff marks booking as no-show
@e2e exclude covered by BookingServiceTest::testMarkNoShowIncrementsCustomerNoShowCount (phpunit): MarkNoShow saves status no-show and raises the customer's noShowCount from 2 to 3.

- **GIVEN** a confirmed Booking with `startAt` 30 minutes in the past
- **WHEN** staff marks it as no-show
- **THEN** the Booking status MUST transition to `no-show` and the customer's no-show count MUST increment by 1

#### Scenario: No-show is recorded even without payment method
@e2e exclude covered by BookingServiceTest::testMarkNoShowIncrementsCustomerNoShowCount (phpunit): a customer without a payment method on file and no payment provider wired: the booking still moves to no-show, the history names the staff UID and the customer's noShowCount goes from 2 to 3.

- **GIVEN** a Booking is marked no-show and the customer has no payment method on file
- **WHEN** the status is set
- **THEN** the no-show MUST be recorded and the count incremented (fee charging is deferred to member 08)

### Requirement: REQ-APT-013 Booking Status Lifecycle

@e2e exclude transition legality and the statusHistory append are server-side guards; an illegal transition is not offerable from the UI at all (the admin actions are gated before they render), so a browser cannot exercise the rejection path; asserted by tests/Unit/Service/BookingServiceTest.php (testInvalidStatusTransitionIsRejected, testLegalAndTerminalBookingTransitions, testRescheduleBookingPreservesOriginalAndCreatesNew).

The system MUST enforce a valid status transition flow: pending-deposit → confirmed
→ completed/no-show/cancelled, with rescheduled as a parallel branch.

**Feature tier**: V1

#### Scenario: Status transitions are validated
@e2e exclude covered by BookingServiceTest::testInvalidStatusTransitionIsRejected (phpunit): Confirmed to pending-deposit throws InvalidArgumentException and nothing is saved.

- **GIVEN** a Booking with `status: "confirmed"`
- **WHEN** an attempt is made to transition directly to `"pending-deposit"`
- **THEN** the system MUST reject the transition (invalid direction)

#### Scenario: Rescheduled bookings preserve original
@e2e exclude covered by BookingServiceTest::testRescheduleBookingPreservesOriginalAndCreatesNew (phpunit): The original booking is updated in place to status rescheduled with its history kept, not deleted.

- **GIVEN** a Booking with `status: "confirmed"` is rescheduled
- **WHEN** the reschedule completes
- **THEN** the original Booking MUST have `status: "rescheduled"` (not deleted), and its data MUST remain for audit purposes

#### Scenario: Status history is logged
@e2e exclude covered by BookingServiceTest::testCancelBookingFreePolicyDoesNotChargeWithinWindow (phpunit): a cancellation appends {status, changedAt, changedBy, reason} with changedBy the signed-in user's UID and the reason given, and keeps the earlier entry; every status change goes through the same appendHistory.

- **GIVEN** any Booking status change occurs
- **WHEN** the change is saved
- **THEN** `statusHistory` MUST be appended with `{status, changedAt, changedBy, reason}` where `changedBy` is the Nextcloud user UID

### Requirement: REQ-APT-005 Public Booking API

@e2e exclude HTTP-contract scenarios stated in terms of a status code and a response body for `GET /portal/services`, `POST /portal/book` and `POST /portal/reschedule` — an API contract, not a rendered surface; asserted by tests/Unit/Controller/PortalControllerTest.php (testServicesReturnsBookableList, testBookCreatesBookingForValidInput, testBookRejectsInvalidEmail, testRescheduleRejectsInvalidSignature, testRescheduleRejectsExpiredSignature) and tests/Unit/Service/AppointmentEmailServiceTest.php (testSignedTokenHasFourParts, testSigningIsDeterministic).

The system MUST provide a public, unauthenticated API at `/portal/*` where customers
list services, query availability, create bookings, and reschedule/cancel via signed
links.

**Feature tier**: V1

#### Scenario: List bookable services without auth
@e2e exclude covered by PortalControllerTest::testServicesReturnsBookableList (phpunit): The public services endpoint answers 200 with the bookable service list.

- **GIVEN** Services with `bookableOnline: true` exist
- **WHEN** `GET /portal/services` is called without authentication
- **THEN** the response MUST be 200 with the bookable services and MUST NOT require login

#### Scenario: Submitting booking creates Booking record

- **GIVEN** a valid booking form payload (name, email, phone, serviceId, startAt)
- **WHEN** `POST /portal/book` is called
- **THEN** a Booking MUST be created with `status: pending-deposit` (if deposit required) or `status: confirmed` (if no deposit), `source: "portal"`, and the customer's email/phone linked

#### Scenario: Invalid email is rejected
@e2e exclude covered by PortalControllerTest::testBookRejectsInvalidEmail (phpunit): A malformed email gets 400 with the static message 'Invalid email' and no booking is created.

- **GIVEN** a booking payload with a malformed email
- **WHEN** `POST /portal/book` is called
- **THEN** the response MUST be 400 with a static validation message (never a stack trace)

#### Scenario: Reschedule requires a valid signed link
@e2e exclude covered by PortalControllerTest::testRescheduleRejectsInvalidSignature (phpunit): A bad HMAC signature gets 410 and the booking is not rescheduled.

- **GIVEN** a reschedule request with an expired or invalid HMAC signature
- **WHEN** `POST /portal/reschedule` is called
- **THEN** the response MUST be 410 (link expired/invalid)

#### Scenario: Signed links are generated with expiry
@e2e exclude covered by AppointmentEmailSignedLinksTest::testConfirmationLinksAreHmacSignedAndExpireAfterThirtyDays (phpunit): Both mailed deep links carry an HMAC-SHA256 signature over bookingId.action.expiry that expires 30 days after sending.

- **GIVEN** a confirmed Booking
- **WHEN** reschedule/cancel deep-links are generated
- **THEN** they MUST be signed with HMAC-SHA256 via `IURLGenerator` and MUST expire after 30 days

### Requirement: REQ-APT-005A Public Booking Portal UI

The system MUST provide a public, unauthenticated web portal at `/book/{serviceSlug}`
where customers self-book appointments.

**Feature tier**: V1

#### Scenario: Customer books without login

- **GIVEN** a Service with `bookableOnline: true` and available slots exist next Tuesday
- **WHEN** a customer visits `/book/haircut`
- **THEN** they MUST see the service details, a date picker, an available slot picker (15-minute intervals), and a form for name+email+phone
- **AND** they MUST NOT be required to log in or create an account

#### Scenario: Unavailable dates are disabled in picker

- **GIVEN** available slots exist only on Tuesday and Thursday
- **WHEN** the customer views the date picker
- **THEN** dates other than Tuesday/Thursday MUST be visually disabled or grayed out

#### Scenario: Confirmation page shows booking summary

- **GIVEN** a booking was created successfully
- **WHEN** the customer lands on `/booking-confirmation/{bookingId}`
- **THEN** the page MUST display the service, resource, date/time, status, and price, plus a "confirmation email sent" notice and reschedule/cancel links

### Requirement: REQ-APT-006 Booking Confirmation Email


The system MUST send a confirmation email immediately after a Booking is created or a
deposit is paid, including an `.ics` calendar attachment and signed reschedule/cancel
links.

**Feature tier**: V1

#### Scenario: Confirmation email sent on booking creation
@e2e exclude covered by AppointmentEmailServiceCoverageTest::testConfirmationComposesBodyIcsAndStampsBooking (phpunit): SendConfirmation dispatches a mail naming service, date/time, resource, price and the signed reschedule link, and stamps confirmationSentAt.

- **GIVEN** a Booking is created with `status: "confirmed"`
- **WHEN** the create action completes
- **THEN** a confirmation email MUST be dispatched within 1 minute
- **AND** `confirmationSentAt` MUST be set on the Booking
- **AND** the email MUST include service name, date/time, resource name, price, and signed deep-links for reschedule and cancel

#### Scenario: Email includes `.ics` attachment
@e2e exclude covered by AppointmentEmailServiceCoverageTest::testConfirmationComposesBodyIcsAndStampsBooking (phpunit): The confirmation attaches appointment.ics as text/calendar with a CRLF VCALENDAR/VEVENT carrying UID, DTSTART, DTEND and SUMMARY.

- **GIVEN** the confirmation email is being composed
- **WHEN** the content is built
- **THEN** it MUST include an `.ics` (iCalendar) attachment per RFC 5545

### Requirement: REQ-APT-007 Reminder Email and SMS

@e2e exclude a cron path — the trigger is ReminderDispatchJob::run() 24 hours before a booking, which a browser session can neither schedule nor observe; asserted by tests/Unit/BackgroundJob/ReminderDispatchJobTest.php and tests/Unit/Service/AppointmentEmailServiceTest.php.

The system MUST send a 24-hour reminder email and optional SMS before each
appointment.

**Feature tier**: V1

#### Scenario: Reminder sent 24 hours before appointment

- **GIVEN** a confirmed Booking with `startAt: 2026-05-25T14:00:00Z`
- **WHEN** the ReminderDispatchJob runs on 2026-05-24 14:00
- **THEN** a reminder email MUST be dispatched
- **AND** `reminderSentAt` MUST be set on the Booking
- **AND** if SMS is configured, an SMS reminder MUST also be sent

#### Scenario: Reminder includes reschedule/cancel links
@e2e exclude covered by AppointmentEmailSignedLinksTest::testReminderCarriesTheSameSignedLinksAsTheConfirmation (phpunit): The reminder body carries the same validly signed reschedule and cancel links as the confirmation.

- **GIVEN** the reminder is being composed
- **WHEN** the content is built
- **THEN** it MUST include the same signed deep-links for reschedule and cancel as the confirmation email

### Requirement: REQ-APT-010 Deposit-Required Bookings

The system MUST support optional deposits: bookings requiring deposits are created
with `status: "pending-deposit"`, the slot is held for 15 minutes, and on successful
payment `status` transitions to `confirmed`.

@e2e exclude every scenario here needs a configured openconnector PaymentService and a hosted-checkout redirect; the CI instance provisions no payment provider (tests/e2e/ci-seed.sh seeds only the register, the reporting currency and the demo dataset), and the slot-release path is a background job; asserted by tests/Unit/Service/AppointmentDepositServiceTest.php (testCreateDepositSessionReturnsSessionUrl, testCreateDepositSessionReturnsUnavailableWhenPaymentServiceMissing, testIsDepositExpiredHonoursFifteenMinuteWindow, testHandlePaymentCallbackConfirmsOnPaidStatus) and tests/Unit/BackgroundJob/AppointmentDepositTimeoutJobTest.php.

Initiating the payment session is not sufficient on its own: the portal MUST
also **forward the customer to the hosted checkout** by returning the session's
URL as `paymentRedirect` on the booking response. A booking that is created in
`pending-deposit` without a redirect can never be paid, and the 15-minute
timeout then releases the slot — losing both the booking and the deposit.

**Feature tier**: V1

#### Scenario: Deposit required booking holds slot

- **GIVEN** a Service with `requiresDeposit: true`, `depositAmount: 20.00`
- **WHEN** a customer submits the booking form
- **THEN** a Booking MUST be created with `status: "pending-deposit"`, the slot MUST be held for 15 minutes, and a payment session MUST be initiated via openconnector

@e2e exclude partly covered by tests/Unit/Service/BookingServiceTest.php::testCreateBookingCreatesPendingDepositWhenDepositRequired (phpunit: a service that requires a deposit starts the booking in `pending-deposit` with the deposit amount snapshotted), tests/Unit/Service/AppointmentDepositServiceTest.php::testIsDepositExpiredHonoursFifteenMinuteWindow and ::testReleaseExpiredDepositCancelsAsSystem (phpunit: the hold lasts 15 minutes, 899 seconds in and 900 out, and an expired one is cancelled by the system) and PortalControllerTest::testBookDepositServiceOpensPaymentSession (phpunit: the payment session opens). Not asserted: that the slot itself is withheld from availability while the hold lasts, and that the session is started through openconnector.

#### Scenario: Customer is forwarded to the hosted checkout
@e2e exclude covered by PortalControllerTest::testBookDepositServiceOpensPaymentSession (phpunit): A 20.00 deposit opens the session with 2000 cents and returns its checkout URL as paymentRedirect.

- **GIVEN** a Service with `requiresDeposit: true`, `depositAmount: 20.00`
- **WHEN** a customer submits the booking form
- **THEN** the deposit session MUST be opened with the amount expressed in integer cents (20.00 EUR → 2000)
- AND the booking response's `paymentRedirect` MUST be the session's hosted checkout URL
- AND the response MUST NOT return a null `paymentRedirect` while a deposit is due and payable

#### Scenario: No redirect when no charge is due
@e2e exclude covered by PortalControllerTest::testBookNonDepositReturnsNullPaymentRedirect (phpunit): A service without deposit opens no payment session and returns a null paymentRedirect.

- **GIVEN** a Service with `requiresDeposit: false` (or a deposit amount of 0)
- **WHEN** a customer submits the booking form
- **THEN** no payment session MUST be opened
- AND `paymentRedirect` MUST be null

#### Scenario: Payment provider unavailable degrades safely
@e2e exclude covered by PortalControllerTest::testBookDepositWithoutPaymentProviderKeepsTheBooking (phpunit): with the deposit session failing, POST /portal/book still creates and keeps the booking (no cancel), answers paymentRedirect null and logs the failure; the timeout job releases the slot (AppointmentDepositTimeoutJobTest).

- **GIVEN** a deposit-required Service and an unavailable / unconfigured openconnector PaymentService
- **WHEN** a customer submits the booking form
- **THEN** the Booking MUST still be created and preserved
- AND `paymentRedirect` MUST be null rather than a fabricated URL
- AND the failure MUST be logged, leaving the 15-minute timeout job to release the slot

#### Scenario: Slot released on payment timeout
@e2e exclude covered by AppointmentDepositServiceTest::testReleaseExpiredDepositCancelsAsSystem (phpunit): An expired deposit cancels the booking as the system actor, which cancelBooking stores as cancelled-by-business.

- **GIVEN** a Booking with `status: "pending-deposit"` and payment not completed within 15 minutes
- **WHEN** 15 minutes elapse
- **THEN** the Booking MUST transition to `cancelled-by-business` and the slot MUST be released

#### Scenario: Status transitions to confirmed on payment success
@e2e exclude covered by AppointmentDepositServiceEdgesTest::testAPaidCallbackStampsTheBooking (phpunit): A paid callback calls confirmBooking (which fires the confirmation email seam) and saves depositPaidAt.

- **GIVEN** a Booking with `status: "pending-deposit"` and the customer completes PSD2-compliant payment
- **WHEN** openconnector confirms payment
- **THEN** the Booking MUST transition to `confirmed`, `depositPaidAt` MUST be set, and a confirmation email MUST be sent

### Requirement: REQ-APT-011A No-Show and Late-Cancellation Fee Charging


The system MUST charge no-show and late-cancellation fees via openconnector when a
payment method is on file.

**Feature tier**: V1

#### Scenario: No-show fee is charged if configured
@e2e exclude covered by AppointmentPaymentProviderTest::testChargeNoShowFeeQueuesChargeWhenPaymentMethodOnFile (phpunit): A 25.00 EUR no-show charge is sent to the payment source and noShowFeeChargedAt is saved.

- **GIVEN** a Service with `noShowFee: 25.00` and a Booking marked no-show with a payment method on file
- **WHEN** the no-show status is set
- **THEN** a 25 EUR charge MUST be queued via openconnector with `noShowFeeChargedAt` set on success

#### Scenario: No-show without payment method is logged but not charged
@e2e exclude covered by AppointmentPaymentProviderTest::testChargeNoShowFeeSkippedWhenNoPaymentMethod (phpunit): Without a payment method token no charge call is made and nothing is saved.

- **GIVEN** a Booking is marked no-show and the customer has no payment method on file
- **WHEN** the status is set
- **THEN** no charge MUST be attempted (the no-show is still recorded by member 04)

#### Scenario: Late cancellation fee is charged
@e2e exclude covered by AppointmentPaymentProviderTest::testChargeCancellationFeeStampsCancellationField (phpunit): A 50.00 late-cancellation charge is sent to the payment source and cancellationFeeChargedAt is saved.

- **GIVEN** a late cancellation that member 04 has determined is chargeable (50 EUR)
- **WHEN** the cancellation completes
- **THEN** a 50 EUR charge MUST be queued via openconnector

### Requirement: REQ-APT-012 Walk-In Queue


The system MUST support walk-in arrivals (WalkInTicket) for businesses that mix
scheduled and unscheduled service.

**Feature tier**: V1

#### Scenario: Walk-in ticket created on arrival
@e2e exclude the /walk-in page has no add action (showAdd false), so a browser cannot create a ticket; creation with status waiting and the computed estimatedReadyAt are asserted by tests/Unit/Service/WalkInQueueServiceTest.php (testCreateTicketSeatsWaitingAndComputesEta).

- **GIVEN** a customer walks into a barbershop without an appointment
- **WHEN** staff creates a WalkInTicket with `serviceId: (haircut)`, `displayName: "Mr. Jansen"`
- **THEN** a WalkInTicket MUST be created with `status: "waiting"`, `arrivedAt: now`, and `estimatedReadyAt` computed from gaps in the current schedule

#### Scenario: Queue rebalances as appointments complete
@e2e exclude background job: WalkInQueueRebalanceJob recalculates estimatedReadyAt off the page; asserted by tests/Unit/BackgroundJob/WalkInQueueRebalanceJobTest.php.

- **GIVEN** the queue has 3 waiting customers
- **WHEN** a staff member completes an appointment (Booking status → completed)
- **THEN** the WalkInQueueRebalanceJob MUST recalculate `estimatedReadyAt` for all waiting tickets

#### Scenario: Staff calls next customer from queue
@e2e exclude covered by WalkInQueueServiceTest::testCallNextPicksOldestWaitingAndAssignsResource (phpunit): CallNext saves the oldest waiting ticket with status called.

- **GIVEN** the WalkInQueuePanel is displayed with a "Call next" button
- **WHEN** staff clicks "Call next"
- **THEN** the first waiting WalkInTicket MUST transition to `status: "called"`

#### Scenario: Serving and abandoning tickets
@e2e exclude covered by WalkInQueueServiceTest::testServeTicketStampsActualServedAt (phpunit): Serving saves status served with actualServedAt set; abandoning is asserted by testAbandonTicketTransitionsToAbandoned.

- **GIVEN** a called WalkInTicket
- **WHEN** staff clicks "Serve" (or "Abandon")
- **THEN** the ticket MUST transition to `served` with `actualServedAt` set (or `abandoned`)

### Requirement: REQ-APT-018 Bi-Directional Calendar Sync

@e2e exclude both directions of this sync cross the `calendar` leaf app, which the CI instance does not install (tests/e2e/ci-seed.sh provisions only pipelinq + openregister), and the hourly refresh is a BackgroundJob `run()` with no browser surface; asserted by tests/Unit/Service/AppointmentCalendarLeafProviderTest.php (testGetBlockedTimesConvertsLeafEventsToBlocks, testPushBookingEventCreatesVeventViaLeaf, testPushBookingEventMovesNotDuplicates) and tests/Unit/BackgroundJob/AvailabilityCacheRefreshJobTest.php (testJobInvalidatesEveryResourceAcrossHorizon, testJobContinuesPastPerResourceErrors).

The system MUST react to staff calendar blocks (vacation, lunch, meetings) synced by
the `calendar` leaf every 5 minutes, and MUST push created Bookings back to staff
calendars by creating VEVENTs through the leaf.

**Feature tier**: V1

#### Scenario: Calendar-synced block is respected in availability

- **GIVEN** a staff member has a "lunch" event 12:00-13:00 in their calendar
- **WHEN** the `calendar` leaf (via email-calendar-sync) syncs the calendar
- **THEN** within 5 minutes the AvailabilityCache MUST be invalidated, and no customer can book that staff member 12:00-13:00

#### Scenario: Booking is pushed to staff calendar via the leaf
@e2e exclude covered by AppointmentCalendarLeafProviderTest::testPushBookingEventCreatesVeventViaLeaf (phpunit): One event is created through the calendar leaf with customer and service in the title and the booking deep link in the description.

- **GIVEN** a Booking is created for staff member X on 2026-05-25 14:00
- **WHEN** the Booking is confirmed
- **THEN** a VEVENT MUST be created in X's calendar **through the `calendar` leaf's create API** (not a pipelinq-local CalDAV write) with customer name, service, and a deep-link back to the Booking

#### Scenario: AvailabilityCache is refreshed hourly
@e2e exclude covered by AvailabilityCacheRefreshJobTest::testJobInvalidatesEveryResourceAcrossHorizon (phpunit): Run() invalidates every resource for today plus 30 days; per-resource errors are logged and skipped in testJobContinuesPastPerResourceErrors.

- **GIVEN** the AvailabilityCacheRefreshJob runs
- **WHEN** `run()` executes
- **THEN** the cache for all active Resources MUST be invalidated for today+30 days, with per-resource errors logged and skipped

### Requirement: REQ-APT-014 Customer Timeline Integration

The system MUST display all Bookings on the Customer detail page, showing past and
future appointments with status, service, resource, and time.

**Feature tier**: V1

#### Scenario: Bookings visible on customer detail

- **GIVEN** a Customer has 5 past and 2 future Bookings
- **WHEN** an agent opens the Customer detail page
- **THEN** a "Bookings" section MUST display all 7 bookings chronologically with service name, resource name, date/time, status badge, and a link to the Booking detail

#### Scenario: Bookings section shows empty state if none exist

- **GIVEN** a Customer with no Bookings
- **WHEN** the Customer detail page is loaded
- **THEN** the Bookings section MUST display an empty state message (not an error)

### Requirement: REQ-APT-015 Admin Booking Management

The system MUST provide admin views for staff to manage Services, Resources, and
Bookings: list, create, edit, and delete.

**Feature tier**: V1

#### Scenario: Service list shows all services with filters

- **GIVEN** the admin opens the Services list page
- **WHEN** the page loads
- **THEN** a `CnIndexPage` list MUST display all Services with columns for name, duration, price, and status, with filters by status and bookableOnline

#### Scenario: Service detail allows editing all fields

- **GIVEN** an admin opens a Service detail page in edit mode
- **WHEN** they modify name, price, or multiStep configuration
- **THEN** changes MUST be saved to OpenRegister and the AvailabilityCache MUST be invalidated for all Resources using that Service

#### Scenario: Booking detail shows status actions

- **GIVEN** an admin opens a confirmed Booking detail page in the future
- **WHEN** the page renders
- **THEN** buttons for "Markeren als afgerond", "Markeren als niet verschenen", "Reschedule", and "Cancel" MUST be available, wired to the booking endpoints

### Requirement: REQ-APT-017 Compliance and Audit Trails

The system MUST provide AVG right-to-be-forgotten (pseudonymize, not delete), NL
Boekhoudplicht 7-year retention, and WCAG 2.1 AA accessibility on the public portal.

**Feature tier**: V1

#### Scenario: AVG right-to-be-forgotten pseudonymizes data

@e2e exclude erasure is delegated to OpenRegister's erase API in pseudonymise mode and the assertion is about the STORED shape (hashed name/email/phone, Booking row retained, aggregates unchanged) — no pipelinq screen renders a pseudonymised booking, and the CI instance has no right-to-be-forgotten UI entry point; asserted by tests/Unit/Service/DataDeletionServiceTest.php (testDelegatesToOrEraseInPseudonymiseMode, testHeldBookingRowSurvivesErasure, testDryRunPassesThroughWithoutMutating).

- **GIVEN** a customer exercises right-to-be-forgotten
- **WHEN** the request is processed
- **THEN** customer name, email, and phone on Bookings MUST be replaced with hashes (e.g. `sha256(email)`), but Booking records MUST NOT be deleted (7-year retention)
- **AND** aggregates (counts, totals) MUST remain unchanged

#### Scenario: Bookings are never auto-deleted

@e2e exclude a retention sweep is a background code path whose ABSENCE of an effect is the assertion; a browser cannot observe "a sweep ran and deleted nothing", and no sweep is triggerable from the UI; asserted by tests/Unit/Service/DataDeletionServiceTest.php (testHeldBookingRowSurvivesErasure), which is the one path that could remove a Booking row and proves it does not.

- **GIVEN** Bookings in terminal statuses (completed/cancelled/no-show)
- **WHEN** any retention sweep runs
- **THEN** the Booking records MUST be retained (no auto-delete), with the audit trail preserved

#### Scenario: Portal is WCAG 2.1 AA accessible

- **GIVEN** the public booking portal is tested with axe-core and keyboard navigation
- **WHEN** the tests run
- **THEN** zero WCAG AA violations MUST be found, all form fields MUST have associated labels, and colour MUST NOT be the sole carrier of information

### Requirement: REQ-APT-019 Unit Tests and Code Quality

@e2e exclude both scenarios are assertions about the TOOLCHAIN, not about the product: "phpcs/phpstan/phpmd report zero violations" and "composer test passes with >=80% service coverage" are static analysis and a coverage ratchet, which a browser cannot observe at all. They are enforced by `composer check:strict` and by the `PHP Quality` + `PHPUnit` jobs in .github/workflows/code-quality.yml.

Every new PHP service, controller, and background job MUST have PHPUnit tests; code
MUST pass phpcs, phpstan, and phpmd.

**Feature tier**: V1

#### Scenario: Code passes linters

- **GIVEN** all new PHP code is committed
- **WHEN** pre-commit hooks run
- **THEN** `phpcs`, `phpstan`, and `phpmd` MUST report zero violations

#### Scenario: Services meet coverage threshold

- **GIVEN** the booking services have unit tests
- **WHEN** `composer test` runs
- **THEN** all tests MUST pass with ≥80% coverage for services

### Requirement: REQ-APT-020 Internationalization (i18n)


All user-visible strings in the portal, admin UI, and email templates MUST have
English and Dutch translations. No hardcoded strings.

**Feature tier**: V1

#### Scenario: Portal displays in Dutch when locale is nl

- **GIVEN** the Nextcloud instance is configured for Dutch locale
- **WHEN** a customer visits `/book/haircut`
- **THEN** all labels, buttons, and placeholders MUST display in Dutch

#### Scenario: Translation key parity

- **GIVEN** `l10n/en.json` and `l10n/nl.json`
- **WHEN** the files are compared
- **THEN** they MUST have identical key sets (no missing keys) and no component MUST contain hardcoded user-visible strings

### Requirement: A saved composition step shows its product name (REQ-RAF-040)

After a user saves a service's composition steps, every step with a product
SHALL show the product's name at once. A product whose name could not be read
SHALL be asked for again on the next change, not shown as its uuid until reload.

#### Scenario: A step is saved with a product

- GIVEN a service in step editing
- WHEN the user picks "Locatiebezoek" for a step and saves
- THEN the step table shows "Locatiebezoek"

### Requirement: The booking page names the customer and the service (REQ-RF-020)

The booking page's data block SHALL show the customer's name and the
service's name, not their ids. The customer SHALL be looked up as a contact
first and as a client second. While a name loads the block SHALL show a
placeholder. When no object is found the id SHALL stay visible.

#### Scenario: A booking shows names

- GIVEN a booking for contact Sanne de Vries and service Haircut
- WHEN the user opens the booking
- THEN the data block shows "Sanne de Vries" as customer and "Locatiebezoek" as service

### Requirement: The booking timeline is the library timeline widget (REQ-RP2-001)

The booking page SHALL show its timeline through the nextcloud-vue `timeline`
widget. The timeline SHALL list the moments the booking holds: created,
deposit cleared, confirmation mail sent, reminder sent, starts, ends,
cancelled and no-show fee charged, each only when set. It SHALL include the
booking's audit trail, so a status change shows as a dated change with who
made it, and each `statusHistory` entry with its status and reason. A moment in the future SHALL be marked as upcoming.

#### Scenario: A confirmed booking

- GIVEN a booking created on 1 May, deposit cleared on 2 May and starting on 10 May
- WHEN the user opens the Timeline tab on 5 May
- THEN the timeline lists created, deposit cleared and starts in that order
- AND starts is marked upcoming

#### Scenario: A status change

- GIVEN a user cancels a booking
- WHEN the user opens the Timeline tab
- THEN the change shows with its time and the user who made it

### Requirement: A new service keeps the product of its steps (REQ-R3-004)

When a user creates a service with composition steps, every step SHALL be saved
with the product, quantity and unit the user picked.

#### Scenario: Create a service with a product step
@e2e exclude covered by tests/vitest/serviceFormSteps.spec.js::saves the product, quantity and unit of a step (vitest): saving the New service form emits the step with productId, quantity 8 and unit hour

- GIVEN the New service page
- WHEN the user adds a step with the product "Implementatie", 8 hours, and saves
- THEN the saved step SHALL carry the product's id, the quantity 8 and the unit `hour`

### Requirement: Service values read as words (REQ-APT-READABLE-VALUES)
Every enum on the appointmentService and appointmentResource schemas, and the
resource type of a service step, MUST declare `x-enum-labels` with an en and an
nl catalogue entry. The service page MUST show the cancellation policy and each
step's resource type as their label.

#### Scenario: A saved service
- **GIVEN** a service with cancellation policy `free` and a step of resource type `staff`
- **WHEN** a user opens the service page
- **THEN** the Policies card MUST read "Free" under Cancellation policy
- **AND** the composition table MUST read "Staff" under Resource type

### Requirement: The server expires cached availability when a resource or service changes

When a resource is created, changed or deleted, the server SHALL delete every cached availability row of that resource.
When a service is created, changed or deleted, the server SHALL delete the cached availability of every resource whose
type is one of the service's required resource types before or after the change, or of every resource when the service
names none. This SHALL hold for every writer (the pages, the API, an import, a sync) and SHALL run after the write, outside
the request. The pages SHALL NOT delete cache rows themselves.

#### Scenario: Working hours change through the API
@e2e exclude covered by AvailabilityCacheInvalidationListenerTest::testAChangedResourceExpiresItsOwnCache (phpunit): An updated resource object queues a deferred job that calls invalidateResource for that resource.

- GIVEN a resource with cached availability for the next week
- WHEN its working hours are changed through the OpenRegister API
- THEN the cached days of that resource are deleted and the next slot search computes them again

#### Scenario: A service needs another resource type
@e2e exclude covered by AvailabilityCacheInvalidationListenerTest::testAChangedServiceExpiresTheResourcesOfItsOldAndNewTypes (phpunit): A service going from room to room and staff invalidates the cache for both resource types.

- GIVEN a service that needed rooms and now needs rooms and advisers
- WHEN the service is saved
- THEN the cached availability of every room and every adviser is deleted

### Requirement: The booking context names the service and the customer

The booking page SHALL show the booking's service and customer by name (the customer a contact or a client), its deposit
with when it was paid, and a link to the booking it was rescheduled from when there is one.

#### Scenario: A rescheduled booking

- GIVEN a booking rescheduled from an earlier one
- THEN the Service and customer card names the service and the customer and links to the earlier booking

### Requirement: A walk-in ticket records its desk and when the customer left

A walk-in ticket MAY name the desk the customer is called to. The Left action MUST set the status to abandoned and record the moment in `leftAt`.

#### Scenario: a customer leaves the queue
@e2e exclude covered by walkInQueue.spec.js::Left marks the ticket abandoned and stamps when the customer left (vitest): the Left action puts status abandoned and leftAt 09:55 on the ticket.

- GIVEN Joke Smit is waiting in the walk-in queue
- WHEN the employee chooses Left on her row at 09:55
- THEN her ticket is abandoned with `leftAt` 09:55

### Requirement: A table inside a booking card is a flat frame

The resource and service pages SHALL draw a table inside a card in a frame with a hairline border, 8px corners and no shadow.

#### Scenario: A resource's working hours

- **GIVEN** the resource Fatma Yildiz
- **WHEN** an admin opens it
- **THEN** Werktijden and Vakanties show their tables in flat 8px frames inside their cards

### Requirement: A service reads in Overview and History tabs

The service page SHALL show the service's details, rules and steps in an Overview tab and its audit trail in a History tab, with the Actions menu at the end of the tab row.

#### Scenario: Reading what changed on a service

- **GIVEN** the service Aanvraag paspoort
- **WHEN** an admin opens it and picks Geschiedenis
- **THEN** the page shows who changed the service and when, and the Acties menu stays at the end of the tab row

### Requirement: The services list reads as words (REQ-APT-LIST-READABLE)
The services list MUST show the same words as the service page. The Status
column MUST show the label from the schema's `x-enum-labels` ("Active", not
"active") and keep its colour. The Online column MUST read "Yes" or "No".

#### Scenario: An active service that customers can book online
- **GIVEN** a service with status `active` and `bookableOnline` true
- **WHEN** a user opens the services list
- **THEN** the Status column MUST read "Active" in a green badge
- **AND** the Online column MUST read "Yes"

#### Scenario: A service that is not bookable online
- **GIVEN** a service with `bookableOnline` false
- **WHEN** a user opens the services list
- **THEN** the Online column MUST read "No"

### Requirement: Services and resources share one page with tabs (REQ-SRG-001)

The app SHALL show services and resources on one page with the tabs Services and Resources, each carrying its count. The routes `/services` and `/resources` SHALL open that page on the matching tab. The services tab SHALL offer the views All, Bookable online, Draft and Archived with counts, and the columns Service (name with the description beneath), Duration, Buffer before / after, Price ("No price set" when empty), Online, Booked on (the required resource types) and Status, and SHALL show the footnote that a service is booked on the resources whose type and skills it asks for and that changing a duration clears the cached free slots.

#### Scenario: Opening resources from the menu
- GIVEN an administrator in the Set up the app menu
- WHEN they click Resources
- THEN the Services and resources page opens on the Resources tab at `/resources`

#### Scenario: Views with counts
- GIVEN seven services, five bookable online, one draft
- WHEN the services tab loads
- THEN the views read All 7, Bookable online 5, Draft 1, Archived 0

### Requirement: Each service shows the resources that match it (REQ-SRG-002)

The system SHALL compute, with the same eligibility rule the booking path uses, which active and bookable resources can do a service, and SHALL show per service in the list a line naming its required skills and resource types followed by the number of matching resources, and on the service page a list Resources that can do this with each resource's name, type and maximum concurrent bookings or skills. A service that no resource matches SHALL show "No resource matches" as a warning.

#### Scenario: A passport service with four matching resources
- GIVEN the service "Passport or ID card application" asks for skill civil affairs and a room
- AND four active, bookable resources meet that
- WHEN the services list loads
- THEN its line reads "Skill civil affairs, a desk · 4 resources match"

#### Scenario: Nothing matches
- GIVEN a draft service that asks for skill registrar and no resource has it
- WHEN the service page opens
- THEN Resources that can do this shows "No resource matches" as a warning

### Requirement: A service page shows how busy the service is (REQ-SRG-003)

The service page SHALL show a Bookings figure with the number of bookings for the service that start in the current week and the number of no-shows in the current month, and a list Appointments for this service with its upcoming bookings (date and time, customer, resource, status), each linking to its booking.

#### Scenario: Bookings this week
@e2e exclude covered by tests/Unit/Service/BookingFiguresServiceTest.php::testAServiceCountsThisWeeksBookingsAndThisMonthsNoShows (phpunit): the figures endpoint answers bookingsThisWeek and noShowsThisMonth, which the service page's stat tile reads with the caption 'this week, {noShowsThisMonth} no-shows this month' (ServiceDetail.vue SERVICE_SIDE_COLUMN); run green locally.
- GIVEN 38 bookings for "Passport application" this week and 4 no-shows this month
- WHEN the service page opens
- THEN the figure reads 38 with "this week, 4 no-shows this month"

### Requirement: A resource page shows how much of its bookable time is booked (REQ-SRG-004)

The resource page SHALL show a This week figure with the number of bookings assigned to the resource in the current week and the share of its bookable time they fill, where bookable time is its working hours this week minus its vacations. A resource with no bookable time this week SHALL show the count without a share.

#### Scenario: A desk clerk's week
- GIVEN Fatma Yildiz works 33 hours this week and her 22 bookings fill 24.4 of them
- WHEN her resource page opens
- THEN the figure reads 22 with "bookings, 74% of the bookable time"

#### Scenario: On holiday all week
@e2e exclude covered by BookingFiguresServiceTest::testAResourceOnVacationAllWeekHasNoShare (phpunit): a resource on vacation the whole week reports its booking count (1) with zero bookable minutes and a null share, so the page has no percentage to show.
- GIVEN a resource on vacation for the whole week
- WHEN its page opens
- THEN the figure shows the count and no percentage

### Requirement: A service's composition is edited in place and can name products (REQ-BSP-001)

ServiceDetail SHALL let an administrator edit the multi-step composition in
its own card, with Save and Cancel, without opening the general Edit dialog.
A step SHALL be able to name a product from the catalogue, with a quantity
and a unit (hour, day, month, year or piece). Saving SHALL expire the cached
availability as every service save does. Service information and Policies
SHALL sit side by side on a wide screen.

#### Scenario: An administrator composes the OpenWoo app service

- GIVEN products "Implementation", "Hosting" and "SLA" in the catalogue
- WHEN the administrator chooses Edit steps on the OpenWoo app service and adds three steps: Implementation 8 hours, Hosting 1 month, SLA 1 year
- AND saves the steps
- THEN the composition shows the three products with "8 hours", "1 months" and "1 years"

#### Scenario: Cancel leaves the composition as it was
@e2e exclude covered by tests/vitest/serviceStepsCancel.spec.js::ServiceDetail cancelling the steps editor leaves the service with its two steps and saves nothing (vitest): the editor works on a copy of the steps, changing or adding a step and choosing Cancel leaves the service's steps as they were and sends no save

- GIVEN a service with two steps
- WHEN the administrator edits the steps and chooses Cancel
- THEN the service still has its two steps

### Requirement: The booking page works in tabs and keeps no audit table (REQ-BSP-002)

BookingDetail SHALL show its timeline, resource assignments, notes and
documents as tabs inside the page grid. Notes SHALL use the notes leaf. The
page SHALL NOT render its own audit table; the timeline SHALL list the
booking's status changes.

#### Scenario: A front desk employee adds a note to a booking

- GIVEN a confirmed booking
- WHEN the employee opens the Notes tab and adds a note
- THEN the note is stored through the notes leaf, as on a lead

#### Scenario: The timeline shows a status change

- GIVEN a booking whose status went from pending deposit to confirmed
- WHEN the employee opens the Timeline tab
- THEN it lists "Status: Confirmed" at the moment of the change

### Requirement: A walk-in operator works the queue on a manifest page

The app SHALL offer a walk-in queue page, declared in the manifest over the `walkInTicket` schema, that lists today's
waiting tickets in arrival order and lets the operator call the next ticket, serve it, or mark it abandoned. The page
SHALL use library widgets and declared actions; it SHALL NOT be a pipelinq component.

#### Scenario: The operator calls the next walk-in

- GIVEN three walk-in tickets waiting today
- WHEN the operator chooses Call next
- THEN the oldest waiting ticket is called and leaves the waiting list

### Requirement: A booking can name its request

An appointment booking SHALL be able to reference one ticket (`ticket`, optional). The booking page SHALL show that
ticket's title, reference, status and handler in a "Linked request" card that opens the ticket, and SHALL say "Not
linked to a request" when there is none.

#### Scenario: Sanne's site visit

- **GIVEN** a booking whose `ticket` is request PQ-2026-0417
- **WHEN** a user opens the booking
- **THEN** the Gekoppeld verzoek card SHALL show PQ-2026-0417 and open its ticket page

### Requirement: A desk works the walk-in queue from one page (REQ-APT-BOARD-004)
The app MUST offer a walk-in queue page listing today's walk-in tickets oldest first, with Call next calling the customer who has waited longest, and per row Call in for a waiting customer, Help for a called one and Left for either.

#### Scenario: Call next
- **GIVEN** two waiting customers
- **WHEN** the employee picks Call next
- **THEN** the customer who arrived first MUST become called

#### Scenario: Help a called customer
- **GIVEN** a called customer
- **WHEN** the employee picks Help
- **THEN** the ticket MUST be served with the time it was served

### Requirement: The resource page reads as its board (REQ-APT-BOARD-005)
The resource page MUST show the resource type and status as labelled pills, a breadcrumb to Resources, and working hours and vacations side by side.

#### Scenario: A staff resource
- **GIVEN** an active staff resource
- **WHEN** an employee opens it
- **THEN** the pills MUST read Staff and Active in the reader's language

### Requirement: The appointments list reads as its board (REQ-APT-BOARD-001)
The appointments list MUST be titled Appointments and MUST show a count line, the chips Today, This week, Mine and Unconfirmed with their counts, and the columns When (the start and end time of day), With whom (the customer's name), About (the subject over how it was booked), Location or desk, Handler and Status (the status label).

#### Scenario: The list shows what an appointment is about
- **GIVEN** a booking from 14:00 to 15:00 with a subject and a handler
- **WHEN** an employee opens the appointments list
- **THEN** the When cell MUST read "14:00 to 15:00" in the reader's language
- **AND** the About cell MUST show the subject with how it was booked beneath it

#### Scenario: Mine narrows to the reader's own appointments
@e2e exclude Declarative quick filter on the assignee field, asserted on the built manifest; no e2e user owns a booking.
- **GIVEN** bookings handled by several employees
- **WHEN** the employee picks the Mine chip
- **THEN** the list MUST show only the bookings whose handler is that employee

### Requirement: The appointment page keeps its actions in view (REQ-APT-BOARD-002)
The appointment page MUST show Confirm deposit, Mark completed, Mark no-show, Reschedule and Cancel as a row of buttons under the title, each disabled while it does not apply to the booking. Send reminder MUST be on the When and where card, beside the reminder line, when a reminder can be sent.

#### Scenario: A finished booking keeps the row
- **GIVEN** a booking whose status is completed
- **WHEN** an employee opens it
- **THEN** the five status actions MUST be shown and disabled

### Requirement: The reschedule and cancel dialogs say what happens (REQ-APT-BOARD-003)
The reschedule dialog MUST show the current slot and the new slot, just as long, and say the customer gets a new confirmation. The cancel dialog MUST name the appointment, the cancellation charge rule, the refunded deposit when one was paid, and that the booking stays in the list as cancelled.

#### Scenario: Rescheduling keeps the length
@e2e exclude covered by tests/vitest/rescheduleBookingDialogEdges.spec.js 'keeps the slot length when the end is after the start' (vitest): the reschedule dialog shows the new slot with the booking's own length, 'same length'
- **GIVEN** a booking from 14:00 to 15:00
- **WHEN** the employee picks 10:00 on another day
- **THEN** the dialog MUST show the new slot as 10:00 to 11:00, same length

### Requirement: A user can send a booking link that offers the free slots in their own calendar

The system SHALL give a user a shareable booking link whose page offers only the slots that are free in that user's calendar and books the chosen slot into it.

#### Scenario: A busy hour is not offered
@e2e exclude covered by BookingLinkServiceTest::testABusyHourIsNotOfferedAndABookingLandsInTheCalendar (phpunit): the 11:00 and 11:30 slots are not offered, 10:00 is, and the booked slot lands in the owner's calendar with the booker's name.

- GIVEN a user with a meeting on Tuesday at 11:00
- WHEN the recipient of their booking link opens it
- THEN Tuesday 11:00 is not offered
- AND after the recipient picks Tuesday 10:00, an event at that time with the recipient's name is in the user's calendar

#### Scenario: The booking link goes into a ticket reply

- GIVEN a saved reply for the portal with the text "Pick a moment that suits you: {{agent.bookingLink}}"
- WHEN an agent picks it in the answer to the customer on a ticket
- THEN the answer holds the agent's own booking link in place of the placeholder

### Requirement: The booker moves or cancels an appointment booked through a link

The confirmation mail of an appointment booked through a booking link SHALL carry the address of a page where the booker cancels the appointment, or moves it by cancelling it and picking a new moment from the same link's week. A cancellation SHALL be listed as cancelled under "Booked through the link" and SHALL be mailed to the owner with the event as an iCalendar METHOD:CANCEL, asking the owner to remove it from their calendar; the system does not change the event in the owner's calendar. An appointment that has started, or was cancelled already, SHALL NOT be changed from that page.

#### Scenario: The booker cancels from the confirmation
@e2e exclude covered in part by BookingLinkAppointmentsTest::testCancellingTellsTheOwnerOnce (phpunit): cancelling marks the booking cancelled in the owner's list and tells the owner once with the event's UID; BookingLinkConfirmationTest::testTheOwnerIsToldOfACancellationWithTheEventToRemove proves the mail carries METHOD:CANCEL, and BookingLinkAppointmentPageControllerTest::testCancelAndMove proves the page answers cancelled; the rendered page and a delivered mail are not proven here.

- GIVEN Sanne booked Tuesday 10:30 through Daan's booking link
- WHEN she opens the address in her confirmation mail and chooses Cancel appointment
- THEN the page says the appointment is cancelled
- AND Daan's list under "Booked through the link" shows her appointment as cancelled
- AND Daan gets a mail with the cancellation of the event attached, asking him to remove it from his calendar

#### Scenario: The booker moves the appointment
@e2e exclude covered in part by BookingLinkAppointmentPageControllerTest::testCancelAndMove (phpunit): choosing Move cancels the appointment and redirects to the link's week with `moved=1`; the notice the week shows for that flag and booking a new moment are not proven here.

- GIVEN Sanne booked Tuesday 10:30 through Daan's booking link
- WHEN she opens the address in her confirmation mail and chooses Pick another moment
- THEN the appointment is cancelled as above
- AND the week of Daan's free slots opens with the notice that her earlier appointment is cancelled, so she books a new moment

#### Scenario: A started appointment is not changed
@e2e exclude covered in part by BookingLinkAppointmentsTest::testAStartedAppointmentCannotBeCancelled (phpunit): an appointment at or past its start reads as past, cannot be cancelled and nobody is told; BookingLinkAppointmentPageControllerTest::testTheAppointmentOpensWithMoveAndCancel and ::testARefusedChangeSaysWhy prove the page state is closed and a change answers 409; the wording that points to the confirmation mail is not proven here.

- GIVEN Sanne's appointment started at 10:30
- WHEN she opens the address in her confirmation at 10:45
- THEN the page offers neither Cancel nor Move and says to reply to the confirmation mail instead

### Requirement: A walk-in visitor gets a queue number

A new walk-in ticket SHALL get the next queue number of that day, shown to the visitor when they are added. Call next SHALL show the number of the visitor being called. Numbers start again at 1 each day.

#### Scenario: Two visitors on one morning
- GIVEN no walk-in tickets today
- WHEN the desk adds Anna and then Bram to the walk-in queue
- THEN Anna gets number 1 and Bram number 2
- AND after Call next the queue page shows that number 1 is being called
- @e2e exclude to be covered with the build task
