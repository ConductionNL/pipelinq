# Retire the in-app customer portal

Story: ConductionNL/pipelinq#6319, split from #5670. The removal itself is done by #6320, #6321 and #6322.

## Why

Pipelinq carries two customer portals. The first is the in-app portal under `/portal`: its own login, sessions, second factor, tenants, delegation, audit and data screens, built from 18 `Portal*` controllers, about 50 classes in `lib/Service/Portal`, 21 `Portal*` contracts and the `src/portal` Vue app. The second is pipelinq's contribution to Portaliq (`lib/Portal/`, the `portal-contribution` capability), which Portaliq renders in the shared external portal.

ADR-046 and ADR-108 place citizen and client access in Portaliq. #1299 planned "contribution first, then retire the in-app surface", and the contribution shipped on 2026-10-07. Ruben found that the in-app portal no longer works (#2037, #2038, #2041), so no live traffic has to be carried over. What is left is code that every quality gate, every refactor and every reviewer still has to read.

Deleting it blind is not safe. Some classes under `lib/Service/Portal` and five `Portal*` controllers serve the contribution: Portaliq forwards its endpoint actions (accept a quote, sign it, reply to a message, ask a question, approve or resolve a request) to pipelinq routes under `/api/portal/*`. This change records, per file and per route, what stays and what goes, so the removal slices can delete code without breaking the contribution.

## What changes

- The `customer-portal` capability is removed: all fifteen of its requirements (`specs/customer-portal/spec.md`). Each removal names where the behaviour lives now, or why it is dropped.
- `design.md` holds the inventory: every in-app portal file marked `keep`, `move` or `remove` with the removal slice that handles it, and every one of the 58 `portal*` routes with its Portaliq contribution entry or the reason it is dropped.
- The booking portal stays. It is anonymous (signed tokens, no portal login) and only shares the page shell, which is narrowed to the public pages.
- `portal-contribution` is unchanged.

No code is removed by this change. #6320 (login and account), #6321 (administration, tenants, delegation, audit, export, cleanup) and #6322 (data screens and their services) do the removal, each following its rows in the inventory.

## Out of scope

- Any change to the contribution's behaviour.
- New contribution collections for invoices or POS orders. The in-app screens for those are dropped; if clients need them in Portaliq, that is a new story.
- The appointment booking portal (`appointment-booking`).
