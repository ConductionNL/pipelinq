# appointment-booking Specification (delta)

## Purpose

Requirements for capability matrix rows whose behaviour no requirement stated yet. Rows: `meeting-link`.

## ADDED Requirements

### Requirement: A user can send a booking link that offers the free slots in their own calendar

The system SHALL give a user a shareable booking link whose page offers only the slots that are free in that user's calendar and books the chosen slot into it.

#### Scenario: A busy hour is not offered

- GIVEN a user with a meeting on Tuesday at 11:00
- WHEN the recipient of their booking link opens it
- THEN Tuesday 11:00 is not offered
- AND after the recipient picks Tuesday 10:00, an event at that time with the recipient's name is in the user's calendar

#### Scenario: The booking link goes into a ticket reply

- GIVEN a saved reply for the portal with the text "Pick a moment that suits you: {{agent.bookingLink}}"
- WHEN an agent picks it in the answer to the customer on a ticket
- THEN the answer holds the agent's own booking link in place of the placeholder
- @e2e exclude covered by tests/vitest/savedReplyPicker.spec.js (the picker fills the link it reads from GET /api/booking-link)

### Requirement: The booker moves or cancels an appointment booked through a link

The confirmation mail of an appointment booked through a booking link SHALL carry the address of a page where the booker cancels the appointment, or moves it by cancelling it and picking a new moment from the same link's week. A cancellation SHALL be listed as cancelled under "Booked through the link" and SHALL be mailed to the owner with the event as an iCalendar METHOD:CANCEL, asking the owner to remove it from their calendar; the system does not change the event in the owner's calendar. An appointment that has started, or was cancelled already, SHALL NOT be changed from that page.

#### Scenario: The booker cancels from the confirmation

- GIVEN Sanne booked Tuesday 10:30 through Daan's booking link
- WHEN she opens the address in her confirmation mail and chooses Cancel appointment
- THEN the page says the appointment is cancelled
- AND Daan's list under "Booked through the link" shows her appointment as cancelled
- AND Daan gets a mail with the cancellation of the event attached, asking him to remove it from his calendar
- @e2e exclude covered by tests/Unit/Service/BookingLink/BookingLinkAppointmentsTest.php and tests/Unit/Controller/BookingLinkAppointmentPageControllerTest.php (a guest page with a mail; the live walk needs a mail catcher)

#### Scenario: The booker moves the appointment

- GIVEN Sanne booked Tuesday 10:30 through Daan's booking link
- WHEN she opens the address in her confirmation mail and chooses Pick another moment
- THEN the appointment is cancelled as above
- AND the week of Daan's free slots opens with the notice that her earlier appointment is cancelled, so she books a new moment
- @e2e exclude covered by tests/Unit/Controller/BookingLinkAppointmentPageControllerTest.php::testCancelAndMove and BookingLinkPageControllerTest.php::testTheWeekSaysAnEarlierAppointmentWasCancelled

#### Scenario: A started appointment is not changed

- GIVEN Sanne's appointment started at 10:30
- WHEN she opens the address in her confirmation at 10:45
- THEN the page offers neither Cancel nor Move and says to reply to the confirmation mail instead
- @e2e exclude covered by tests/Unit/Service/BookingLink/BookingLinkAppointmentsTest.php::testAStartedAppointmentCannotBeCancelled

### Requirement: A walk-in visitor gets a queue number

A new walk-in ticket SHALL get the next queue number of that day, shown to the visitor when they are added. Call next SHALL show the number of the visitor being called. Numbers start again at 1 each day.

#### Scenario: Two visitors on one morning
- GIVEN no walk-in tickets today
- WHEN the desk adds Anna and then Bram to the walk-in queue
- THEN Anna gets number 1 and Bram number 2
- AND after Call next the queue page shows that number 1 is being called
- @e2e exclude to be covered with the build task
