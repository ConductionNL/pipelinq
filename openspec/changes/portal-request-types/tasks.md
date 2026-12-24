# Tasks: portal-request-types

- [x] 1.1 ticket properties `requestType`, `affectedApp`, `topic`, `appToInstall` (register.d fragment, ticket 1.32.0).
- [x] 1.2 `PortalRequestTypes`: types, per-type fields, choice lists ending with Anders and N.v.t.
- [x] 1.3 The client `createRequest` action whitelists the fields and offers the lists.
- [x] 1.4 PHPUnit for the action declaration.
- [x] 2.1 portaliq: an action field condition so the form shows only the chosen type's fields (portaliq#4975), declared here as `visibleWhen` per type field.
- [x] 2.2 Environment list from the client's stackiq environments.
  > `PortalRequestTypes::ENVIRONMENTS`: a `collection` provider over stackiq `clientEnvironment`
  > (portaliq's subject-scoped collection endpoint, so only the client's own), value the id (the
  > uuid `environment` stores), label the host, second line the package. No Anders/N.v.t. on it:
  > the field is a uuid and optional. PHPUnit: `PortalRequestTypesTest`, golden re-recorded.
- [ ] 2.3 App lists from the chosen environment's apps. Needs a dependent options provider in
  portaliq (options from a field of the row picked in another field, plus Anders and N.v.t.);
  until then `affectedApp` and `appToInstall` stay the static app list.
