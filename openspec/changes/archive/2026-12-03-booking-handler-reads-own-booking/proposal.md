---
kind: code
---

# Proposal: booking-handler-reads-own-booking

## Summary

An appointment booking names its handler in `assignee` (the employee who sees the customer, added by
`99-zz-appointment-board.json`). The booking schema has no authorization block of its own, so it follows the
`pipelinq` register's staff block: only `sales`, the configured CRM group and `user:pipelinq-system` read it. A
handler outside the CRM group (a case handler in another team who receives a customer at the counter) cannot read
the booking they are the handler of. Every count of "my appointments today" over `assignee = @me` reads 0 for them.

This change lets the handler of a booking read and update that booking, the way a ticket's collaborators already may
(`99-zzzzzzzzzzzzzzz-collaborators-on-ticket-and-lead.json`). Create, delete and export stay with the staff.
Changing `assignee` to someone else takes the access away again.

Generic: any deployment that hands bookings to employees outside the CRM group gains it; nothing is named after a
demo. The KVK demo is where it showed: Sanne (registratie, not KCC) handles the 11:00 counter appointment and her
start page counted "0 afspraak balie" (board kvk/LpStart: 1).

## Out of scope

- No read group for bookings (`crm_read_group` keeps its four schemas): a handler sees only their own bookings.
- No change to the portal booking flow, which writes as the service account.
