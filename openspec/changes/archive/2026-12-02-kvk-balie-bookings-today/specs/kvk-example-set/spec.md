## ADDED Requirements

### Requirement: The kvk set books today's counter appointments in Utrecht
The kvk example set MUST hold nine appointment bookings that start on the install day at the Utrecht counters, three
of them for an inschrijving, all with day offsets. Sanne Verhoeven MUST be the assignee of exactly one: Fenna Roelofs
at 11:00 at balie 2.

#### Scenario: The team lead's band
- GIVEN the kvk set installed with --daily
- WHEN Ruud Hofstede opens the team page
- THEN "afspraken balie vandaag" reads 9

#### Scenario: Sanne's day
- GIVEN the kvk set installed
- WHEN Sanne's bookings for today are listed
- THEN there is one, Fenna Roelofs at 11:00 at balie 2
