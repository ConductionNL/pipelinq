## Why

The portal's "Meld een storing" button files a request with `requestType: storing`. It arrived with the normal priority, so the operator did not pick it up within the outage promise. `priority` is not a whitelisted intake field, and must stay that way so a client cannot raise her own tickets, so the priority has to follow from the type on pipelinq's side.

## What changes

- A new request ticket of type `storing` is stored with priority `urgent` (P1), on OpenRegister's pre-save event.
- Other types keep the priority they had.
- No portal change: `priority` stays out of `PortalRequestTypes::fields()`.

## Out of scope

Reading a "highest priority this client may report" from her contract (the optional second task of the story): the contract does not carry that field yet.

Source: ConductionNL/pipelinq#5800, ConductionNL/portaliq#5104.
