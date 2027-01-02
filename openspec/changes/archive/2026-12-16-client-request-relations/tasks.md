# Tasks: client-request-relations

- [x] 1.1 ticket property `environment` (stackiq environment uuid, cross-app reference) and `relations` (hidden from forms), register.d fragment, ticket version above every open ticket fragment.
- [x] 1.2 `TicketRelationsListener` writes `relations` on every ticket save: environment (app + version, host), only an environment of the ticket's own client, no uuids.
- [x] 1.2b The agreement entry: shillinq `Contract` title over contractNumber, only an outbound contract that is neither draft nor terminated and only when its counterpartyReference names the ticket client's contactsUid (shillinq names its counterparty by an address book reference).
- [x] 1.3 `clientRequests` projects `relations` with label "Hoort bij"; `environment` and `contract` stay back.
- [x] 1.4 PHPUnit for the listener and the projection (golden re-recorded).
- [x] 2.1 portaliq: generic link-row render for `relations`, kind to in-site route in the site JSON; a "Hoort bij" card under the timeline on mijn-conduction (board conduction/PtTicket) and mijn-commonground. Done in portaliq main: portaliq renders `relations` as link rows with `kindRoutes` (`LinkRowsValue.vue`, linkRows.js; "Hoort bij" on mijn-conduction and mijn-commonground).
