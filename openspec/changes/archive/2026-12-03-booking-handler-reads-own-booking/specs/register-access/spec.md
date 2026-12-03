## ADDED Requirements

### Requirement: The handler of a booking reads and updates it

An appointment booking SHALL be readable and updatable by the Nextcloud user named in its `assignee`, also when that
user is in none of the staff groups. Create, delete and export SHALL stay with the staff (the `sales` group, the
configured CRM group and the system account). The rule SHALL follow the field: a booking whose `assignee` names
another user SHALL NOT be readable through this rule.

#### Scenario: a case handler outside the CRM group counts their own appointment
- **GIVEN** a booking today with `assignee` `sanne`, and `sanne` in no staff group
- **WHEN** `sanne` counts bookings with `assignee = @me` starting today
- **THEN** the count is 1

#### Scenario: another employee's booking stays closed
- **GIVEN** a booking with `assignee` `yusuf`
- **WHEN** `sanne`, in no staff group, lists bookings
- **THEN** that booking is not in the list

#### Scenario: the staff keep their rights
- **WHEN** the register configuration is imported
- **THEN** the booking's create, delete and export lists equal the `pipelinq` register's staff block
