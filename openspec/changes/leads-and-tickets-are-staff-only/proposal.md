# Leads and tickets are staff-only by default, also after an update

## Why
The default rights pipelinq ships for leads and tickets should be the narrow ones: staff read, update and delete them, the public web forms create them, and a portal customer reads only the tickets of their own client organisation. Most of this is on main already (openspec/specs/register-access): `99-zzz-register-access.json` narrows lead and ticket to the staff group `sales` and the system account, `RegisterAccessSync` adds the configured CRM group (`ObjectOwnerAccessPolicy::CRM_GROUP_KEY`) wherever the staff group is granted, and the repair step `DropStaleAuthenticatedGrants` removes plain `authenticated` grants after the register import. Two gaps remain: the base `lead` block in `pipelinq_register.json` still lists `authenticated`, so the narrowing depends on fragment order and the repair step, and a portal customer has no rule for reading the tickets of their own client organisation.

## What changes
- The base `lead` schema in `lib/Settings/pipelinq_register.json` no longer lists `authenticated` for read, update or delete; `create` keeps `public` so the website forms keep working.
- Keep the existing configurable CRM group as the staff group setting (already an admin setting); no second key.
- A portal account reads the tickets of its own client organisation and none of another organisation; leads stay staff-only.
- Extend the existing `DropStaleAuthenticatedGrants` tests with lead and ticket, so an update is proven not to grant `authenticated` read, update or delete on them again.
- The other schemas holding other organisations' data (client, contact, request, contactMoment) are checked for the same pattern.

## Out of scope
- Rights of schemas that are meant to be readable by every signed-in user (product, productCategory, partyKind and similar lookup lists).
