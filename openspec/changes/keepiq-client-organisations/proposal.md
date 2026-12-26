# Keepiq client organisations

## Why

Keepiq hands environment credentials over to a client organisation (keepiq change `client-organisation-scope`). Keepiq does not own the client list: it asks the app that does, through `ClientOrganisationsRequestedEvent`, and offers no form when nobody answers. Pipelinq owns the clients, so until pipelinq answers, the handover page says that no client organisations are available on every instance. This is task 2.1 of keepiq's change (ConductionNL/keepiq#2444).

## What changes

- Pipelinq answers keepiq's `OCA\Keepiq\Event\Handover\ClientOrganisationsRequestedEvent` with one row `{id, name}` per client the staff member may open, `id` being the OpenRegister uuid of the client object.
- The clients are read through OpenRegister with RBAC and multitenancy applied for the signed-in user, so nobody is offered a client they could not open in pipelinq.
- A question for another user than the signed-in one, an unconfigured client schema or a failed read gets no rows.
- The listener is registered by the event's class name, so pipelinq runs unchanged without keepiq.

## Out of scope

- The environments of a client (stackiq) and the contacts of a client (portaliq).
