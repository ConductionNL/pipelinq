# Design: desk appointments

## Decision note: who owns desk appointments

**Pipelinq owns desk appointments.** Dossiq, portaliq and Nextcloud Calendar contribute. Shillinq does not take part.

Three apps each built a booking engine: pipelinq (`appointment-booking`), dossiq (an `AppointmentBackendInterface` over JCC and Qmatic) and shillinq (`bookings-*`). A municipality needs one engine behind its desk, so this note picks one.

| App | Role | Why |
|---|---|---|
| pipelinq | Owner: the engine, the staff side, the walk-in queue | It already has the resident flow (public API, signed move and cancel links, a confirmation with a calendar file), the walk-in queue with calling in, and calendar sync. A desk appointment is a customer contact, and pipelinq is the contact-centre app (KCC). |
| portaliq | Renders the public booking page and the resident's own appointments | ADR-108 places citizen-facing access in portaliq, and ADR-109 has the public portal run the shared manifest runtime. Portaliq already reads appointments (`AppointmentsProviderMethod`). |
| dossiq | Links an appointment to a case; keeps the JCC and Qmatic backends | A municipality that runs JCC G-Plan or Qmatic keeps it. Dossiq's own local backend was retired (dossiq#10488), so a later change lets dossiq read pipelinq's bookings through OpenRegister as its local backend. |
| Nextcloud Calendar | The staff member's own agenda | Through pipelinq's existing two-way calendar sync (REQ-APT-018). |
| shillinq | None | Its engine serves commercial bookings with deposits, invoices and recurring series. Merging the two engines is a separate decision, not part of this change. |

### Checked against the rules

- **ADR-022 (apps consume OpenRegister abstractions).** Locations, services, resources and bookings are OpenRegister objects in pipelinq's register. Dossiq and portaliq read them through OpenRegister, not through a pipelinq PHP call, so no phantom cross-app call appears (ADR-041).
- **Procedures are configuration, code is generic.** An office, its opening hours, its closing days, a product's duration per extra person and its documents to bring are all data. Nothing in the code names a passport or a municipality. A hair salon with two branches uses the same fields.
- **Names are English.** `appointmentLocation`, `maxPersons`, `documentsToBring`. Dutch appears only in labels, translations and the Zuiddrecht example set.

## How municipal systems do it

JCC G-Plan, Qmatic Orchestra and TIMEBLOCKR share one model: an appointment is a **product** at a **location** in a **time slot**, for a number of **persons**. Their public booking flows run in the same order:

1. Choose one or more products (passport, identity card, registering a move). Products come from the municipality's product catalogue (PDC), named after the national product list (UPL).
2. Choose the number of persons. The duration grows per extra person.
3. Choose the office. Each office has its own opening hours and closing days.
4. Choose a date and a slot. The system offers only slots where a desk and a qualified member of staff are free for the whole duration.
5. Leave details. With DigiD the system prefills them from the BRP (Haal Centraal BRP bevragen).
6. Get a confirmation by mail and often SMS, with a calendar file, the address and the documents to bring, and a link to move or cancel.

On the staff side the systems keep opening hours per office, desks per office, staff with their products, blocked slots (training, closing days), a day agenda per desk and a walk-in queue with ticket numbers and calling in on a waiting-room screen. They integrate with the BRP for prefill, with the PDC for products, and with ZGW case systems so an appointment can start or join a case.

Dossiq's backend contract already follows this model: `getTimeslots(productId, locationId, date)`, book, cancel and reschedule. Adding a location to pipelinq makes its engine fit the same contract.

## Data model

### `appointmentLocation` (new)

| Property | Type | Notes |
|---|---|---|
| `name` | string, required | "Stadskantoor" |
| `address` | string | Shown in the confirmation |
| `timeZone` | string | IANA name, default `Europe/Amsterdam` |
| `openingHours` | array of `{day, openTime, closeTime}` | Same shape as a resource's `workingHours` |
| `closingDays` | array of `{date, reason}` | Holidays, a training day |
| `status` | `active` / `inactive` | An inactive office offers no slots |

### Changes to existing schemas

| Schema | Property | Notes |
|---|---|---|
| `appointmentService` | `locationIds` | Offices that offer it; empty means all |
| | `maxPersons` | Default 1 |
| | `minutesPerExtraPerson` | Default 0 |
| | `documentsToBring` | Array of strings, shown in the confirmation |
| | `productReference` | URI into the product catalogue, optional |
| `appointmentResource` | `locationId` | Optional; empty means not tied to an office |
| `appointmentBooking` | `locationId` | Optional; the free-text `location` stays |
| | `persons` | Default 1 |

All new properties are optional with defaults, so every existing service, resource and booking stays valid. The schemas ship as a new fragment, `lib/Settings/register.d/47-desk-appointments.json`, merged after `45-appointment-booking.json`.

### Availability

A slot at a location is free when all of these hold:

- The location is active, open at that time and not closed that day.
- Every resource the service needs is at that location (or has no location) and free for the whole duration.
- The duration is `durationMinutes + (persons - 1) * minutesPerExtraPerson`, plus the buffers.

The existing availability cache stays per resource. The location's hours are applied when the slots are computed from the cached free blocks, so a change to the opening hours expires nothing.

## Open points

- Several products in one appointment (a passport and an identity card at once). The multi-step service covers this when a municipality defines the combination as one service. A free combination by the resident is a later story.
- Ticket numbers on a waiting-room screen. The walk-in queue already numbers tickets; the screen is a later story.
