# Contract figures as an engine template

## Why
Pipelinq computes its contract figures in its own code: `RecurringRevenueService` (the recurring revenue summary and the renewal figures), `ContractFiguresService` (one contract's figures) and the appointment figures behind `AppointmentFiguresController`. OpenRegister's report engine already computes, exports and schedules report templates with the caller's read rights. Keeping a second report path in the app means two places to fix and no exports or schedules for these figures. Procedures are configuration, so the report becomes a template `contract-figures` that pipelinq ships and the engine renders (story ConductionNL/pipelinq#6891, split from ConductionNL/pipelinq#5662, the same move the loyalty report made in `loyalty-report-template`).

## What changes
- The contract fragment of pipelinq's register configuration (`lib/Settings/register.d/96-contract-renewal.json`) ships a report template `contract-figures` over `salesContract`.
- Section `recurringRevenue`, over the contracts that earn revenue (`status` active or expiring), with `dateField: none`: the render period does not narrow it, because recurring revenue is a figure of today's contracts, not of the contracts created in the period:
  - `mrr`: SUM of `valuePerInterval` for monthly contracts, plus the quarterly sum / 3, plus the annual sum / 12; one-off contracts add nothing. Two decimals.
  - `arr`: the same expression times 12. Two decimals.
  - `activeCount` and `expiringCount`: COUNT per status.
- Section `renewals`, over the renewed and churned contracts whose `endDate` falls in the render period (`dateField: endDate`, both days included; a contract without an end date is not counted, as today):
  - `renewed` and `churned`: COUNT per status.
  - `renewalRate`: renewed / (renewed + churned) x 100, one decimal, 0 when none ended.
  - `churnedMrr`: the churned contracts' monthly value, normalised as for `mrr`. Two decimals.
- A parity test runs the old `RecurringRevenueService` and the shipped template over one fixture and compares every figure; a second one does the same for `BookingFiguresService::serviceFigures()` and the template `appointment-figures`.
- The old code stays in this slice; the next slice points the routes and the insights block at the engine and removes it.

## Differences from the old figures
- **ARR from the unrounded MRR.** The old code rounds MRR to the cent and then multiplies by 12; the template multiplies the unrounded monthly figure. A single quarterly contract of 100 gives 399.96 in the old code and 400.00 in the template. The template's figure is the exact one, so this difference is deliberate. The parity test pins it.
- **An empty renewal period.** The old code answers a renewal rate of 0 when no contract ended in the period. The template divides by zero there; the engine reads a column it cannot compute as 0, as documented for calculated columns, so the figure stays 0.
- **One contract's figures stay out.** `ContractFiguresService` works out one contract's notice date, days to its end and invoices sent and due in the year. Those are properties of one object read on its detail page, not an aggregation over contracts, so they are not report figures and stay where they are.
- **The appointment figures are a template of their own.** The service figures count bookings of one service, so they need a run-time parameter and another data source than the contract figures. They are the template `appointment-figures` over `appointmentBooking`, with a required `serviceId` and `dateField: startAt`, leaving out cancelled and rescheduled bookings. The old code counts bookings this week and no-shows this month, two windows relative to today, while the engine renders one period, so the service page renders the template twice: once for this week for the bookings, once for this month for the no-shows.
- **The engine compares calendar days.** The old code reads `startAt` in the server's time zone. The parity fixture uses times without a zone, so both codes see the same day. A booking stored in UTC near midnight can fall on another day for the engine; the slice that points the route at the engine checks this on a live render before the old code goes.
- **The resource figures keep one division in the route.** `bookedShare` divides booked minutes by bookable minutes worked out from the resource's opening hours and vacations. That is not an aggregation over bookings, so the route keeps that division, as the loyalty route keeps its liability multiplication. Moving the booked-minutes sum into a template is left to the slice that removes the old code.

## Out of scope
The contracts, their lifecycle and the invoicing hand-off. They are not reports.

Story: ConductionNL/pipelinq#6891
