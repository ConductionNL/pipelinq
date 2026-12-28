# An organisation reads this month's service levels against its targets

Story: ConductionNL/pipelinq#5602. It unblocks task 4 of ConductionNL/portaliq#5104 (REQ-CSP-004, "The month against the targets").

## Why

The client portal's tickets page shows how the supplier did this month against the agreed service levels (board conduction/PtTickets): the first-response target, the average first response this month, and how far within the target that is. Pipelinq already keeps each ticket's SLA targets (`slaStatus`), its first answer (`firstResponseAt`) and the agreement meter per ticket, but no figure over the month, so the portal has nothing to draw.

The rest of what portaliq#5104's task 0 asked of pipelinq is already on main: priority on the organisation's requests, the paused clock in the `agreement` summary, followers, the status timeline, replies with files and marking a request as resolved (see the portal-contribution requirements on each).

## What changes

- A `serviceLevels` block on the `clientOrganisation` collection, backed by the provider method `clientServiceLevels`. The organisation record is scoped `id` = `clientId`, so portaliq calls the provider with an id it has already proven to be the caller's, the same convention as `messages`, `timeline` and `documents`. A collection of its own would need a register schema, which a computed figure has not. The block holds one row per target kind for the current month: per target kind (first response, resolution) the agreed duration, the average measured over the organisation's request tickets answered or resolved this month, the number of tickets measured, and the margin to the target.
- The figures are computed server-side from the organisation's own tickets only; no other organisation's tickets are read or counted.
- A month without measured tickets yields the targets with no average, so the portal can say there is nothing to measure yet.

## Out of scope

- Satisfaction (Tevredenheid) figures; a later story once ratings are collected per month.
- The portal page itself (portaliq#5104 task 4).
