# Leads and tickets are staff-only by default, also after an update

## Why
The default rights pipelinq ships for leads and tickets should be the narrow ones: staff read, update and delete them, the public web forms create them, and a portal customer reads only the tickets of their own client organisation. Today the base register still lists broad rights for `lead`, the narrowing depends on a later register.d fragment, and the staff group is the literal name `sales`. Rights narrowed on an instance should also stay narrowed when pipelinq is updated and its register is imported again.

## What changes
- The base `lead` schema in `lib/Settings/pipelinq_register.json` no longer lists `authenticated` for read, update or delete; `create` keeps `public` so the website forms keep working.
- The staff group is read from app config (`staff_group`, default `sales`), set on the admin settings page, instead of a literal group name in the register.
- A portal account reads the tickets of its own client organisation and none of another organisation; leads stay staff-only.
- A repair step on update re-applies the staff-only rights, so an import never grants `authenticated` read, update or delete on lead or ticket again.
- The other schemas holding other organisations' data (client, contact, request, contactMoment) are checked for the same pattern.

## Out of scope
- Rights of schemas that are meant to be readable by every signed-in user (product, productCategory, partyKind and similar lookup lists).
