## ADDED Requirements

### Requirement: The service figures are an engine template
The figures of a service page (bookings this week and no-shows this month) SHALL come from the report template `appointment-figures`, shipped in pipelinq's register configuration and owned by pipelinq. It has one required run-time parameter, `serviceId`, and is windowed on the booking's `startAt`. Cancelled and rescheduled bookings SHALL NOT count. It SHALL be rendered for this week for the bookings figure and for this month for the no-shows figure, and each figure SHALL equal what `BookingFiguresService::serviceFigures()` computes for the same bookings.

#### Scenario: The template gives the same service figures
- **GIVEN** a fixture of bookings of one service and of another, and the figures the current service figures code produces for it
- **WHEN** the template `appointment-figures` renders through the engine for that service, once for this week and once for this month
- **THEN** the bookings of the week and the no-shows of the month equal the old output
@e2e exclude covered by AppointmentFiguresParityTest::testTheTemplateGivesTheOldServiceFigures and ::testTheTemplateIsBoundToOneService (phpunit): the shipped template, read by a fake engine for svc-1, gives the old code's bookings this week and no-shows this month, leaving out cancelled, rescheduled and undated bookings and the other service's; the engine itself is OpenRegister's and is not run here.
