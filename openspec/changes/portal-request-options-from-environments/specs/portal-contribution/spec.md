## ADDED Requirements

### Requirement: The environment and app of a request come from the client's own environments
The client `createRequest` action SHALL declare `optionsFrom` on stackiq `clientEnvironments` for `environment`
(value `id`, label `host`) and for `affectedApp` (the `apps` list of the environment chosen in `environment`,
value and label `name`), with Anders and N.v.t. after the apps. `environment` SHALL offer no escape values,
because it references a stackiq object. The static app list SHALL stay declared as the fallback.

#### Scenario: The environment is one of the client's own
- GIVEN the client `createRequest` action
- THEN `environment` declares `optionsFrom` with app `stackiq`, collection `clientEnvironments`, value `id` and label `host`
- AND it declares no extra options

#### Scenario: The app follows the chosen environment
- GIVEN the client `createRequest` action
- THEN `affectedApp` declares `optionsFrom` with list `apps`, dependsOn `environment`, value and label `name`
- AND its extra options are Anders and N.v.t., in that order
