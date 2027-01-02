# The Social performance page is manifest config

## Why

`SocialPerformance` on `/social-performance` was a hand-written `type: "custom"` view (`SocialPerformanceView`, 355 lines) with its own header, its own sort selects and browser-side arithmetic for the engagement rate. It did not share the fleet's page header, actions or cards. The library now binds a dashboard's table widget to one endpoint with a page-level scope control (ConductionNL/nextcloud-vue#3767, in the pinned 2.313.0-dev.86), so the page can be configuration.

## What changes

- The page becomes a `type: "dashboard"` entry with one `object-table` widget bound to `GET /api/social-performance` and a network select (`@workspace.network`) in the header.
- Each ranking row from the endpoint carries `networkLabel` and `engagementPercent`, so the rate is computed and formatted server side and the table does no arithmetic.
- `SocialPerformanceView`, its registry entry and its two vitest specs are removed; a manifest spec replaces them.

## Out of scope

The endpoint's rights check (the CRM-user guard) and the ranking order are unchanged.
