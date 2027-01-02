# Tasks

## 1. Research (ConductionNL/.github#1436)

- [x] 1.1 Inventory of appointment specs and code in pipelinq, dossiq, planninq, shillinq and portaliq (proposal.md, "What exists today").
- [x] 1.2 How municipal desk appointment systems work and what they integrate with (design.md).
- [x] 1.3 Decision note: owner app and contributors (design.md).
- [x] 1.4 This change, opened as a PR.
- [x] 1.5 Build stories drafted under epic ConductionNL/.github#1298: pipelinq#6762 to #6767, portaliq#6059, dossiq#11157.

## 2. Register

- [x] 2.1 `47-desk-appointments.json`: the `appointmentLocation` schema and the new properties on service, resource and booking, all optional (REQ-APT-DESK-001).

## 3. Availability

- [x] 3.1 Slots respect the location's opening hours, closing days and status, and the resources' location (REQ-APT-DESK-002).
- [ ] 3.2 The duration grows per extra person; more than `maxPersons` is refused (REQ-APT-DESK-002).

## 4. Public booking flow

- [ ] 4.1 The public API lists a service's locations and takes `locationId` and `persons` for slots and bookings (REQ-APT-DESK-003).
- [ ] 4.2 The booking portal page asks for the persons and the office, and skips the office for a single location (REQ-APT-DESK-003).
- [ ] 4.3 The confirmation mail and calendar file carry the address and the documents to bring (REQ-APT-DESK-004).

## 5. Staff side

- [ ] 5.1 The booking list, the appointment board and the walk-in queue filter by location; a walk-in ticket records its location (REQ-APT-DESK-005).
- [ ] 5.2 Location management in the services and resources page.

## 6. Demo

- [ ] 6.1 The Zuiddrecht example set: three services, two locations, desks, staff and bookings (REQ-APT-DESK-006).
