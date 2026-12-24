# Proposal: portal-request-types

## Why

Ruben's review of Mijn Conduction (22 Dec 2026, item 4): a client who files a ticket picks what kind it is, Bug, Storing, Vraag or App of omgeving aanvragen, and answers only the fields that type needs. Today the organisation's request form asks for a title, a description and a category, so the desk has to ask afterwards which environment and which app a bug is about.

## What changes

- The ticket gets `requestType`, `affectedApp`, `topic` and `appToInstall` (register.d fragment, ticket 1.32.0). `environment` already exists.
- `PortalRequestTypes` declares the four standard types, per type the fields that apply, and the choice lists. Every list ends with Anders and N.v.t.
- The client `createRequest` action whitelists those fields and offers the choice lists as static option providers.

## Not in this change

- Showing only the fields of the chosen type: portaliq's action form has no per-field condition yet (its intake forms do, `visibleWhen`). Follow-up in portaliq.
- An app list from the chosen environment's apps: needs a dependent options provider in portaliq that can also offer Anders and N.v.t. (The environment picker itself is in this change, task 2.2.)
- The form's look follows the Mijn Conduction boards.
