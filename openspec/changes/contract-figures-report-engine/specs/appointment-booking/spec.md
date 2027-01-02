## ADDED Requirements

### Requirement: A service's figures read the engine
The route `GET /api/appointment-services/{id}/figures` SHALL answer `bookingsThisWeek` and `noShowsThisMonth` from the render of the report template `appointment-figures` bound to the service: the bookings of this week (Monday to Sunday) from one render and the no-shows of this month from another. It SHALL compute nothing itself. When the engine cannot render the template the route SHALL answer 503 and no zero figures.

#### Scenario: Bookings this week and no-shows this month
- **GIVEN** a privileged caller and a service with bookings in several statuses
- **WHEN** the caller asks for the service's figures
- **THEN** the bookings are those the template counts for this week and the no-shows those it counts for this month, with cancelled and rescheduled bookings left out
@e2e exclude covered by AppointmentFiguresReaderTest::testBookingsComeFromTheWeekAndNoShowsFromTheMonth and AppointmentFiguresParityTest (phpunit): the engine is OpenRegister's and is not run here.

#### Scenario: No engine, no invented figures
- **GIVEN** the template is not installed or its render lacks the section
- **WHEN** a privileged caller asks for a service's figures
- **THEN** the route answers 503
@e2e exclude covered by AppointmentFiguresReaderTest::testARenderWithoutTheSectionFails and AppointmentFiguresControllerTest::testAnUnavailableEngineAnswers503 (phpunit).
