# Tasks: example-set-flows-pass-the-publish-gate

- [ ] 1.1 Rewrite each step config in `zuiddrecht.d/44-flows.json`, `59-welkom-journey-flow.json`, `61-woonportaal-tabs.json`, `66-flows.json` to its node contract (proposal table); keep the step names and positions the boards draw.
- [ ] 1.2 Check the other example sets (`kvk.json`, `zuidwaard`, `frankendesk.json`, `voorbeeldzaken.json`) for the same keys.
- [ ] 2.1 Unit test: every flow step in every example set uses only keys its node accepts (a static key list per node type, with a pointer to the OpenRegister node class).
- [ ] 3.1 Live: `occ openregister:example-set:install zuiddrecht` on NC 34 + PostgreSQL 16 with OpenRegister main publishes all 11 flows and journey-welkom-flow resolves its flow.

## Contract notes (integriq-3, 6 Dec 07:05Z, read from OpenRegister main 5f7b9514 `lib/Service/Flow/Nodes/*::configKeys()` / `validateConfig()`)

Not built yet: the rewrite needs the live install (3.1) to be trusted, and this run had no stack. Per step, what the set uses and what the node accepts:

- `switch` (6 flows, `{"field": ...}`): `configKeys()` is `[]`; drop `field`, the conditions already sit on `exits`.
- `send-email` (4 steps, `template`, `to`): keys `recipients` (string or list, at least one non-empty), `subject`, `body`, `externalRecipients`, `messageCategory`. `template` names become `subject` plus a `body`; the resident is the recipient.
- `send-notification` (6 steps, `to`): keys `recipients` (required), `title`, `message` (required, non-empty).
- `object-write` (2 steps, `target: berichtenbox|dossiq`): `ObjectWriteNode::CONFIG_KEYS` (`register`, `schema`, `fields`, `operation`, `match`, ...); the dossiq handover is better a `link-object` with a `handoff`.
- `wait` (`businessDays: true`): keys `for` / `until` only; drop `businessDays`.
- `link-object` (2 steps, config null): needs either `handoff` or `register` + `schema`, never both; `data` must be an object.
- `trigger-schedule` (5 flows): keys `cron`, `runAs`, timezone; `runAs` must name an existing user (a cast placeholder such as `{{cast:...}}`); a disabled flow may omit it (`validateConfigWhileDisabled`).
- `object-read` (5 steps, `filter` string): keys `register`, `schema`, `filters`, `fanOut`, `limit`, `output`; `filter` becomes `filters`.
- `route` (`field`): keys `rules`, `default`.
- `set-fields` (`fields`): keys `set`, `compute`, `rename`, `remove`, `keepOnlySet`; `fields` becomes `set`.
- `pipelinq.journey-action`: pipelinq's own node, check its `configKeys()` in pipelinq.
