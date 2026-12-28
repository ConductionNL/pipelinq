# The sync group may write, assign and note leads and tickets

## Why
Ruben decided on 28 Dec 2026 that the CRM sync must not run as an administrator. The sync
service account (ConductionNL/hydra#871) is a member of a group `integriq-sync`. What the CRM
sync does on a lead or ticket: create it, read it to match, update it, set `@self.owner` to the
Jira assignee and file Jira comments as notes under their authors. Lead and ticket declare no
`assign`, so OpenRegister refuses a non-admin owner change, and the group holds nothing else.

## What changes
- A `register.d` fragment grants `integriq-sync` `create`, `read`, `update`, `assign` and
  `noteAs` on lead and ticket. No delete, no export, no other schema.
- `assign` and `noteAs` name only `integriq-sync`, so staff and every other caller keep the
  administrator-only behaviour for handing a record over and filing a note under someone else.
- The CRM group sync (`RegisterAccessSync`) grants its group only where the staff group is, so
  it never reaches `assign` or `noteAs`.

## Impact
- The group `integriq-sync` must exist on the instance; the coordinator creates it and adds the
  sync account.
- `noteAs` needs OpenRegister with that governed verb (ConductionNL/openregister#20685)
  installed first: an older OpenRegister refuses a schema naming an unknown verb.
