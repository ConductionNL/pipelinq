# A reopened request keeps its BRP data until it closes again

## Why

A request closing sets `retentionTo` on the BRP persons fetched for it, and closing again moves the date. A reopen
left the date as it was, so BrpRetentionJob could delete a person while the request was open again.

## What changes

- A ticket leaving a closed status queues a reopen. The deferred work saves the persons of the request's lookups
  without `retentionTo`. BrpRetentionJob never deletes a person with an empty date, and the next close sets a fresh one.
- `brpPersoon.retentionTo` is no longer a required property (register fragment, version 1.2.0), so that save is valid.
- A person without a date counts as expired in `BrpCacheService::isUnexpired`, so a reopened request refetches from
  the BRP on its next read. That is the wanted fresh data.
