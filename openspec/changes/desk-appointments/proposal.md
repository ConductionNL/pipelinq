# Residents book a desk appointment online

Story: ConductionNL/.github#1436, under epic ConductionNL/.github#1298. Related open issues: pipelinq#1371, pipelinq#1318, shillinq#1149.

## Why

The "Afspraak maken" page on zuiddrecht.nl only gives a phone number. A resident who wants a new passport, or who has moved, has to call during office hours. Municipalities solve this with a desk appointment system: the resident picks a product, the number of persons, an office and a time slot. Front-desk staff see the day agenda per desk, and walk-ins join the same queue.

Pipelinq already runs most of that engine. Its `appointment-booking` capability has services, resources with working hours, 15-minute availability with buffers, a public booking API, a confirmation mail with a calendar file, move and cancel by signed link, reminders, a walk-in queue with calling in, and two-way calendar sync. What it lacks is the municipal shape: an office (location) with its own opening hours and closing days, the number of persons, the documents to bring, and a link to the municipality's product catalogue.

This change adds that shape as configuration on the existing schemas. It writes no new engine. `design.md` holds the decision note: why pipelinq owns desk appointments, and what dossiq, portaliq and shillinq contribute.

## What exists today

| Part of the flow | Where | State |
|---|---|---|
| Product or service with duration | pipelinq `appointmentService` | Built |
| Number of persons | nowhere | Missing |
| Location (office) with opening hours and closing days | pipelinq booking has a free-text `location` (99-zz-appointment-board); no schema | Missing |
| Desk | pipelinq `appointmentResource` of type `room` | Built, not tied to a location |
| Staff with working hours, vacations and skills | pipelinq `appointmentResource` | Built |
| Date and time slot | pipelinq availability (REQ-APT-003, REQ-APT-016) | Built |
| Personal details | pipelinq public booking API (REQ-APT-005) | Built |
| Prefill from the BRP | pipelinq `HaalCentraalClient` exists for contacts, not used in booking | Missing in the flow |
| Confirmation by mail with a calendar file | REQ-APT-006 | Built |
| Documents to bring, in the confirmation | nowhere | Missing |
| Move and cancel by link | REQ-APT-008, REQ-APT-009 | Built |
| Blocking slots | resource `vacations` | Built per resource; no closing day per location |
| Day agenda for staff | admin booking management (REQ-APT-015), appointment board | Built, no filter per location |
| Walk-in queue and calling in | REQ-APT-012, a ticket records its desk | Built |
| Link to the product catalogue (PDC, UPL) | nowhere | Missing |
| External systems (JCC G-Plan, Qmatic) | dossiq `AppointmentBackendInterface` with JCC and Qmatic backends | Built in dossiq; no local backend since dossiq#10488 |
| Case linked to an appointment | dossiq `case-appointment-via-calendar-leaf` | Spec |
| Resident's own appointments in the portal | portaliq `AppointmentsProviderMethod`, `mijn/AppointmentsBlock.vue` | Built |
| Public booking page in the shared portal | pipelinq anonymous booking portal; ADR-108 places it in portaliq | Built in pipelinq, not yet a portaliq contribution |
| Commercial bookings with deposits and invoices | shillinq `bookings-*` | Built; out of scope here |

## What changes

In this change (first build):

- A new `appointmentLocation` schema: name, address, opening hours per weekday, closing days, and the time zone. A location is configuration, so a municipality adds an office without code.
- `appointmentResource` gains an optional `locationId`. A desk is a `room` resource at a location; a member of staff is a `staff` resource at a location, and someone who works at two offices has one resource per office.
- `appointmentService` gains `maxPersons`, `minutesPerExtraPerson`, `documentsToBring` and an optional `productReference` (a URI into the product catalogue, for example a UPL name), plus `locationIds` for the offices that offer it.
- `appointmentBooking` gains `persons` and `locationId`. The free-text `location` from the board stays for bookings made without one.
- Availability respects the location's opening hours and closing days, and the duration grows with the number of persons.
- The public booking API filters services and slots by location, and accepts the number of persons.
- The confirmation mail lists the documents to bring and the office address.
- The day agenda and the walk-in queue filter by location.
- A Zuiddrecht example set: three products (passport, identity card, registering a move), two offices with opening hours, desks, staff and a few booked slots.

Later changes, each its own story:

- BRP prefill of the resident's details when the resident signs in with DigiD, through `HaalCentraalClient`.
- The booking page as a portaliq contribution, so zuiddrecht.nl renders it in the shared portal (ADR-108, ADR-109). Until then the page links to pipelinq's anonymous booking portal.
- Products synced from the product catalogue (PDC) instead of entered by hand.
- dossiq reads pipelinq's bookings through OpenRegister as its local backend, so a municipality without JCC or Qmatic still has one.
- A waiting-room display for called tickets.

## The Zuiddrecht page

"Afspraak maken" becomes a page with three steps: choose what you come for (and for how many persons), choose an office and a time, and leave your details. The confirmation names the documents to bring. The phone number stays below for residents who cannot book online. The demo needs the example set above.

## Out of scope

- shillinq's bookings engine. It stays the engine for commercial bookings with deposits, invoices and recurring series.
- Payment at booking time.
- Changing dossiq's JCC and Qmatic backends.
