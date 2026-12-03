# Tasks: booking-handler-reads-own-booking

- [x] 1. Fragment `lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzzzzz-booking-handler-access.json`: `appointmentBooking`
  authorization restating the `pipelinq` register block, plus the handler rule on read and update
  - spec_ref: `openspec/changes/booking-handler-reads-own-booking/specs/register-access/spec.md#requirement-the-handler-of-a-booking-reads-and-updates-it`
- [x] 2. Test `tests/Unit/Settings/BookingHandlerAccessTest.php`: merged config, staff verbs unchanged, OpenRegister's
  ConditionMatcher admits the handler only while named
