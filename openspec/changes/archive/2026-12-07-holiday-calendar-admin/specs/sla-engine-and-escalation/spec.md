# sla-engine-and-escalation Delta: holiday-calendar-admin

**Status**: draft
**Scope**: an admin keeps the instance's closing days and default holiday calendar on the Algemeen tab (board PqAdmin, section Feestdagenkalender).

## ADDED Requirements

### Requirement: An admin keeps the closing days on the admin page

The admin page's Algemeen tab SHALL show a Feestdagenkalender section (board PqAdmin) with the instance's default holiday calendar (`sla_default_holiday_calendar`: the Dutch national calendar or none), the holidays and closing days of the coming twelve months, each marked national or own, and a way to add and remove own closing days. An own closing day SHALL be stored in `sla_tenant_holiday_overrides` under the key `*`, and every holiday calendar except `none` SHALL skip it, as it skips the weekend. A national holiday SHALL NOT be removable there. The list SHALL be read from `GET /api/settings/holidays`, which only an admin of the app may call.

#### Scenario: An own closing day is skipped by every calendar
- **GIVEN** an admin adds the closing day "Zuiddrechtse Dag" on 14 May 2027
- **WHEN** a deadline under a policy with `holidayCalendar: nl-feestdagen-rijksoverheid` or `be-feestdagen` would fall on that day
- **THEN** the day MUST be skipped
- **AND** a policy with `holidayCalendar: none` MUST NOT skip it

#### Scenario: The coming days are listed with their kind
- **GIVEN** the default calendar is the Dutch national calendar and one own closing day is set
- **WHEN** the admin opens the Algemeen tab
- **THEN** the section MUST list the coming twelve months' national holidays by name, marked national, and the own day, marked own, in date order
- **AND** only the own day MUST offer Verwijderen

#### Scenario: Choosing no national calendar
- **WHEN** the admin sets Nationale kalender to Geen
- **THEN** `sla_default_holiday_calendar` MUST be `none` and the list MUST show only the own closing days
