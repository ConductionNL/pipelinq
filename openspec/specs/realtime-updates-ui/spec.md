# realtime-updates-ui Specification

## Purpose
Keeps open pipelinq pages current without a reload. Every view rendered from a store subscribes to live updates for the objects it shows, so a lead moved on the board or a ticket changed by a colleague appears where the user is already looking.

## Requirements

### Requirement: Store-rendered views MUST subscribe to live updates for their scope

Views that render from Pipelinq's `createObjectStore`-based object store MUST subscribe to
live updates for the data they display: collection-scoped views subscribe to
`or-collection-{register-slug}-{schema-slug}` per rendered object type, object-scoped views
subscribe to `or-object-{uuid}`. Subscriptions MUST be re-scoped when the viewed scope
changes and released when the view is destroyed. Events are refetch HINTS only: views MUST
refetch through their existing fetch paths and MUST NOT patch rendered state from an event
payload.

@e2e exclude Requires a second concurrent authenticated session plus a notify_push (or poll-tick) round-trip; covered by the shared library's transport tests and manual two-browser verification.

#### Scenario: Pipeline board refreshes when a mapped object changes elsewhere

- **GIVEN** the pipeline board is open with a pipeline mapping the `lead` type
- **WHEN** another user updates a lead in that pipeline
- **THEN** the board receives the `or-collection-{register}-{schema}` hint and re-runs its
  existing `fetchPipelineItems()` path (debounced), so the card moves/updates without a
  manual refresh

#### Scenario: Detail view refreshes when the viewed object changes elsewhere

- **GIVEN** a project / resource / service detail view is open for object `{uuid}`
- **WHEN** another user updates that object
- **THEN** the `or-object-{uuid}` hint triggers the plugin's `fetchObject` refetch into the
  same store cache the view renders from, and the view re-renders the fresh data

#### Scenario: Subscription released on scope change and destroy

@e2e exclude covered by tests/vitest/pipelineBoardLiveSubscriptions.spec.js 'releases the old scope on a change, and stops at an empty one' and 'drops the handles when released while subscribing', and pipelineBoardMoreLogic.spec.js 'cancels a pending refetch and releases the subscriptions on unmount' (vitest): a scope change releases the previous handles, a release that lands while a subscribe is in flight makes the late handles drop, and unmounting cancels the pending refetch and releases once.
- **GIVEN** a live subscription is active for the current scope
- **WHEN** the user switches pipelines (or navigates away)
- **THEN** the previous subscription is released — including one still in flight, which is
  invalidated via an epoch counter and unsubscribes itself on resolution
