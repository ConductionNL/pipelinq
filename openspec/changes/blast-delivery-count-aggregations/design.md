# Design

## Decisions

### The counts are eight named aggregations on the Blast schema

Each is `{ "metric": "count", "from": "blastDelivery", "where": { "blastId": "@self.id", "status": "<status>" } }`, named `<status>Count`. `@self.id` is resolved by OpenRegister against the blast being read, so one declaration serves every blast. This follows the cross-schema form (`from` + `where`) OpenRegister validates at schema save.

### The stored `totals` property stays, read-only, for one release

Dropping it at once would break any consumer that reads `blast.totals` from the API. The property stays on the schema with a description that says it is no longer written and that the aggregations are the source. A later change removes it. Nothing in the app writes it from this change on.

### `updateBlastTotals()` keeps only the sending outcome

A blast in `sending` moves to `sent` when no delivery is queued, or to `failed` when every delivery failed. That needs the counts, so the method reads them (a count of queued and a count of the total) and no longer writes `totals`.

## Open points to verify while building

- That `from: "blastDelivery"` resolves the schema by slug inside the pipelinq register on a running OpenRegister.
- That the aggregations are returned with the blast on read (extend) or through the named-aggregation endpoint, and which the frontend can use without an extra request per blast in a list.
