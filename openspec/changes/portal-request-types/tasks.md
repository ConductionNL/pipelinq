# Tasks: portal-request-types

- [x] 1.1 ticket properties `requestType`, `affectedApp`, `topic`, `appToInstall` (register.d fragment, ticket 1.32.0).
- [x] 1.2 `PortalRequestTypes`: types, per-type fields, choice lists ending with Anders and N.v.t.
- [x] 1.3 The client `createRequest` action whitelists the fields and offers the lists.
- [x] 1.4 PHPUnit for the action declaration.
- [x] 2.1 portaliq: an action field condition so the form shows only the chosen type's fields (portaliq#4975), declared here as `visibleWhen` per type field.
- [x] 2.2 Environment and app lists from the client's stackiq environments (change portal-request-options-from-environments).
- [x] 2.3 The type as a radio card group (`widget: choices`) and the per-type lists as choice pills (`widget: pills`, portaliq#5032), board conduction/PtTicketNew.
- [x] 2.4 The board's 'Wanneer zag je het?' and 'Hoeveel mensen last?' for a bug or outage and 'Gewenste start' for an application: ticket `noticedAt`, `impactScope`, `desiredStart` (register.d fragment, ticket 1.34.0), board conduction/PtTicketNew.
- [x] 2.5 The board's step bar: the createRequest action runs in steps Soort en details / Bijlagen / Verstuur (`PortalRequestSteps`), the attachments being the ticket's existing `attachmentIds` as a portal file field (no schema change).
