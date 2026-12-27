# Blast delivery counts are declared aggregations

## Why

`BlastService::updateBlastTotals()` recounts every BlastDelivery of a blast and rewrites a stored `totals` map after each send, batch, webhook and click. That is a procedure written as code. OpenRegister can declare the same figures on the schema (`x-openregister-aggregations`, ADR-031), so the counts stay right without a recount and without a write on every delivery change.

## What changes

- The Blast schema declares eight `count` aggregations of BlastDelivery, one per status (queued, sent, delivered, bounced, opened, clicked, unsubscribed, complained), each filtered on `blastId: "@self.id"`.
- The blast detail, the A/B test view and the blast note read those aggregations.
- `BlastService::updateBlastTotals()` is reduced to the sending outcome (a blast leaves `sending` when no delivery is queued any more).
- Nothing writes the stored `totals` map any more.

## Out of scope

- Changing the delivery statuses or their transitions.
- New figures: only the eight counts that exist today.

## Impact

Register fragment `lib/Settings/register.d/97-blast-delivery-count-aggregations.json`, `BlastService`, its callers (`WebhookProcessorService`, `TrackingLinkService`, `BlastSendJob`), the frontend readers of `totals`, and their tests.
