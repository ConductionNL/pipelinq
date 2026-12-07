# project-portfolio Delta: estimation-scales-admin

**Status**: draft
**Scope**: the estimation scales are kept on the Algemeen tab (board PqAdmin, section Schattingsschalen).

## ADDED Requirements

### Requirement: An admin SHALL keep the estimation scales on the admin page (REQ-PRJ-010)

An administrator SHALL keep the estimation scales on the admin page's Algemeen tab,
section Schattingsschalen (board PqAdmin): one row per set with its scope, name,
values and status, and Activate or Turn off. Adding a set SHALL take a scope, a name
and comma-separated values; a numeric value SHALL weigh its number and any other
value its position, and a new set SHALL start not active, so adding never changes
which set is in use. Switching a set on SHALL go through the one-active-set rule of
REQ-PRJ-004 on the server; a refusal SHALL name the set to turn off first. The
routes SHALL be for administrators only.

#### Scenario: The sets read as the board
- **GIVEN** Fibonacci (1, 2, 3, 5, 8, 13) active and T-shirt (S, M, L, XL) not active for Projecten, and Uren (1 to 40) active for Taken
- **WHEN** the administrator opens Algemeen
- **THEN** Schattingsschalen lists the three sets with scope, values and Actief or Niet actief, and a ladder longer than eight values reads as its ends ("1 tot 40")
- @e2e exclude covered by vitest `tests/vitest/estimationScaleSettings.spec.js`

#### Scenario: A second active set in one scope is refused with the way out
- **GIVEN** Fibonacci is active for Projecten
- **WHEN** the administrator activates T-shirt for Projecten
- **THEN** the server refuses with 409 and nothing is written
- **AND** the page says "Per scope is één set actief. Zet Fibonacci eerst uit om T-shirt voor Projecten te activeren."
- @e2e exclude covered by PHPUnit `EstimationScaleAdminTest::testASecondActiveSetInOneScopeIsRefused` and the vitest spec

#### Scenario: A new set starts not active
- **WHEN** the administrator adds "T-shirt" for Projecten with values "S, M, XL"
- **THEN** the set is stored with points S (1), M (2), XL (3) and not active
- @e2e exclude covered by PHPUnit `EstimationScaleAdminTest::testANewSetStartsOff`

#### Scenario: Only administrators reach the routes
- **WHEN** a user who is not an administrator calls `/api/settings/estimation-scales`
- **THEN** Nextcloud refuses the call
- @e2e exclude covered by PHPUnit `EstimationScaleControllerTest::testEveryRouteIsAdminOnly`
