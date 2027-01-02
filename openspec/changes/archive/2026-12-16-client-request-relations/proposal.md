# Client request relations

## Why

Board conduction/PtTicket has a card "Hoort bij" under the timeline: what the
ticket is about. It draws two links, each a hexagon icon with a title and one
line under it:

- the environment: "OpenCatalogi 2.4.0" over "zuiddrecht.conduction.cloud",
  linking to the environment page (PtEnvironment);
- the agreement: "SLA Plus 2026" over "artikel 4.2, reactie en oplossing",
  linking to the documents page (PtDocuments).

A ticket has `contract` (a shillinq contract uuid, ADR-066) and `category`
(read as the app), but no link to the client's environment, and the portal must
not receive raw uuids of other apps' objects it cannot open.

## What changes

- A ticket gets `environment`: the uuid of the stackiq `environment` it is
  about (cross-app reference like `contract`, `x-external-register: stackiq`),
  set by staff or by the intake when the client picks an environment.
- A ticket keeps `relations`: a client-safe list written by pipelinq on every
  save (in memory, like `handlerName` and `followerNames`), at most two
  entries, each `{kind, title, detail}`:
  - `environment`: title = the app the ticket is about with its version from
    the environment's `apps` (falls back to the environment's `name`),
    detail = the environment's `host`. Only when the environment's `client`
    is the ticket's own `client`.
  - `agreement`: title = the governing shillinq `Contract`'s title, detail =
    its contractNumber. shillinq names a counterparty by an address book
    reference, so the bound is: the contract's `counterpartyReference` is the
    ticket client's `contactsUid` (or an address book URI ending in it), the
    contract is a customer contract (`direction` outbound, never a
    supplier's) and it is neither a draft nor terminated.
  No uuid is written into `relations`.
- `clientRequests` projects `relations` with label "Hoort bij";
  `environment` and `contract` stay back.
- portaliq: a generic detail render for a list of `{kind, title, detail}`
  as link rows with an icon per kind, where the portal site maps a kind to an
  in-site route (`/mijn/stackiq/clientEnvironments`, the documents page). The
  site JSON places it as its own card "Hoort bij" under the timeline.

## Open points for the builder

- The app shown for a ticket: `category` holds the app name today; match it
  against the environment's `apps[].appId`/name to find the version.
- A stackiq environment and a shillinq contract are read without the saver's
  RBAC (a portal reply saves the ticket), bounded to the ticket's own client.
