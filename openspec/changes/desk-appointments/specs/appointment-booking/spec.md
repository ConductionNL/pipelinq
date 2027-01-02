## ADDED Requirements

### Requirement: An office is a location with its own opening hours (REQ-APT-DESK-001)

The register SHALL declare an `appointmentLocation` schema with `name`, `address`, `timeZone`, `openingHours` (one `{day, openTime, closeTime}` per open weekday), `closingDays` (`{date, reason}`) and `status`. A service SHALL name the locations that offer it in `locationIds` (empty means every location), and a resource and a booking MAY name one `locationId`. Every new property SHALL be optional, so existing services, resources and bookings stay valid.

#### Scenario: A municipality adds an office without code
- GIVEN an administrator of Gemeente Zuiddrecht
- WHEN she creates the location "Stadskantoor" with opening hours Monday to Friday 08:30 to 17:00 and a closing day on 27 April
- THEN the location is stored in OpenRegister
- AND it is offered in the public booking flow for every service whose `locationIds` is empty or names it

#### Scenario: Existing bookings stay valid
- GIVEN a booking created before this change, with no `locationId` and no `persons`
- WHEN it is read or saved
- THEN it validates against the schema and reads as one person at no location

### Requirement: Slots respect the office and the number of persons (REQ-APT-DESK-002)

Availability for a service at a location SHALL offer a slot only when the location is active, open for the whole slot and not closed that day, and when every resource the service needs is at that location (or has no location) and free for the whole duration. The duration SHALL be `durationMinutes + (persons - 1) * minutesPerExtraPerson`, plus the service's buffers. A request for more persons than `maxPersons` SHALL be refused.

#### Scenario: A closing day offers no slots
- GIVEN "Stadskantoor" is closed on 27 April
- WHEN a resident asks for passport slots at "Stadskantoor" on 27 April
- THEN no slot is offered

#### Scenario: Three persons need a longer slot
- GIVEN the service "Paspoort aanvragen" lasts 10 minutes, with 10 minutes per extra person and `maxPersons` 5
- AND a desk at "Stadskantoor" is free from 09:00 to 09:20 and from 10:00 to 11:00
- WHEN a resident asks for slots for 3 persons
- THEN 09:00 is not offered
- AND 10:00 is offered as a 30-minute slot

#### Scenario: Too many persons are refused
- GIVEN `maxPersons` is 5
- WHEN a resident asks for slots for 6 persons
- THEN the request is refused with a message naming the maximum

#### Scenario: A desk at another office does not count
- GIVEN the only free desk at 09:00 belongs to "Wijkpost Noord"
- WHEN a resident asks for slots at "Stadskantoor"
- THEN 09:00 is not offered

### Requirement: The public booking flow chooses an office and the persons (REQ-APT-DESK-003)

The public booking API SHALL list the active locations of a service, accept a `locationId` and a number of `persons` when it lists slots and when it books, and store both on the booking. A service with one location SHALL skip the choice.

#### Scenario: A resident books for two at an office
- GIVEN the services "Paspoort aanvragen" and "Verhuizing doorgeven" at "Stadskantoor" and "Wijkpost Noord"
- WHEN a resident chooses "Paspoort aanvragen", 2 persons, "Wijkpost Noord" and a free slot, and leaves her details
- THEN a booking is stored with `persons` 2 and the `locationId` of "Wijkpost Noord"
- AND the desk and the member of staff are reserved for the whole duration

#### Scenario: One office skips the choice
- GIVEN "Verhuizing doorgeven" is offered only at "Stadskantoor"
- WHEN a resident chooses it
- THEN the flow goes straight to the date and time

### Requirement: The confirmation names the office and what to bring (REQ-APT-DESK-004)

A service SHALL carry `documentsToBring` (a list of short texts) and MAY carry a `productReference` (a URI into the product catalogue). The confirmation mail SHALL name the location and its address, and list the documents to bring. The calendar file SHALL carry the address as its location.

#### Scenario: The passport confirmation lists the documents
- GIVEN "Paspoort aanvragen" lists "Uw huidige paspoort" and "Een pasfoto"
- WHEN a resident books it at "Stadskantoor"
- THEN the confirmation mail names "Stadskantoor" and its address
- AND it lists both documents
- AND the calendar file's location is the address

### Requirement: Staff see the day agenda and the walk-in queue per office (REQ-APT-DESK-005)

The booking list, the appointment board and the walk-in queue SHALL filter by location. A walk-in ticket SHALL record the location it was taken at.

#### Scenario: A front-desk employee sees only her office
- GIVEN bookings today at "Stadskantoor" and at "Wijkpost Noord"
- WHEN an employee opens today's agenda filtered on "Stadskantoor"
- THEN she sees only the bookings at "Stadskantoor", ordered by start time

#### Scenario: Calling in stays within the office
- GIVEN waiting walk-in tickets at both offices
- WHEN an employee at "Stadskantoor" clicks "Call next"
- THEN the oldest waiting ticket of "Stadskantoor" is called

#### Scenario: An office is added
- GIVEN a functional administrator on the services and resources page
- WHEN she adds an office with its address, opening hours and closing days
- THEN it is stored as an `appointmentLocation` object and a desk or service can be assigned to it
- @e2e exclude the page is manifest configuration over the schema-driven form dialog; proven by tests/Unit/Settings/LocationManagementPageTest.php (phpunit), and no live stack was available to record a browser run

### Requirement: The Zuiddrecht example set books desk appointments (REQ-APT-DESK-006)

The example set for Gemeente Zuiddrecht SHALL hold the services "Paspoort aanvragen", "Identiteitskaart aanvragen" and "Verhuizing doorgeven" with their documents to bring, the locations "Stadskantoor" and "Wijkpost Noord" with opening hours, two desks and two members of staff per location, and a few bookings this week.

#### Scenario: The demo offers slots right after import
- GIVEN the Zuiddrecht example set is imported
- WHEN a resident asks for passport slots at "Stadskantoor" next week
- THEN slots are offered on the open weekdays, and none on a closing day
