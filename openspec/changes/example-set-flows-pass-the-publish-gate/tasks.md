# Tasks: example-set-flows-pass-the-publish-gate

- [ ] 1.1 Rewrite each step config in `zuiddrecht.d/44-flows.json`, `59-welkom-journey-flow.json`, `61-woonportaal-tabs.json`, `66-flows.json` to its node contract (proposal table); keep the step names and positions the boards draw.
- [ ] 1.2 Check the other example sets (`kvk.json`, `zuidwaard`, `frankendesk.json`, `voorbeeldzaken.json`) for the same keys.
- [ ] 2.1 Unit test: every flow step in every example set uses only keys its node accepts (a static key list per node type, with a pointer to the OpenRegister node class).
- [ ] 3.1 Live: `occ openregister:example-set:install zuiddrecht` on NC 34 + PostgreSQL 16 with OpenRegister main publishes all 11 flows and journey-welkom-flow resolves its flow.
