# Design: booking-handler-reads-own-booking

## D1. A schema block that restates the register block

OpenRegister applies a register's block to every schema that declares none, and a schema's own block replaces the
register's. So the fragment gives `appointmentBooking` a block of its own that restates the `pipelinq` register
block of `99-zzz-register-access-registers.json` verb for verb (`sales`, `user:pipelinq-system`) and adds one
conditional rule to `read` and `update`:

```json
{"group": "authenticated", "match": {"assignee": "$userId"}}
```

`RegisterAccessSync` adds the configured CRM group wherever `sales` is granted, on schema blocks as on register
blocks, so the CRM group keeps every right it had.

## D2. Sort order

The file is `99-zzzzzzzzzzzzzzzzzzzzzzzz-booking-handler-access.json`, after every fragment that touches the booking
schema, so its lists are the ones that stay (lists replace, they do not merge).

## D3. Update, not only read

The handler marks the appointment completed or no-show. Read alone would leave them looking at a booking they cannot
close. Create, delete and export stay with the staff, as for collaborators on a ticket.
