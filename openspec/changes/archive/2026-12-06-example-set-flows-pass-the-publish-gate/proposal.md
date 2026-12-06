# Example-set flows pass OpenRegister's flow publish gate

## Why

`occ openregister:example-set:install zuiddrecht` (OpenRegister main f97b6e6f, pipelinq development 0d43e61) writes none of pipelinq's flows. All 11 flows in `lib/Settings/example-sets/zuiddrecht.d/` (44-flows, 59-welkom-journey-flow, 61-woonportaal-tabs, 66-flows) are refused by OpenRegister's flow publish gate (`FlowNodePreflight`, reason `node-config-unknown-key` / `node-config-rejected`), and change journey-welkom-flow cannot resolve its flow. The step configs predate the node contracts. Seen live by or-x5 (coordinator queue NOTE 2026-12-06T06:07Z). buildiq had the same cause (buildiq#2105, #2106).

## What changes

Each step's `config` is rewritten to the key set its OpenRegister node accepts, keeping what the step means:

| Node | Refused today | Contract (OpenRegister `lib/Service/Flow/Nodes/`) |
| --- | --- | --- |
| `openregister.switch` | `field` | conditions live on the `exits`; no `field` key (`SwitchNode`) |
| `openregister.send-email` | `template`, `to` | `recipients`, `body`, optional `externalRecipients`, `account`, `messageCategory` (`SendEmailNode`) |
| `openregister.object-write` | `target` | `register`, `schema`, `fields`, `operation`, `match`, ... (`ObjectWriteConfigValidator`) |
| `openregister.wait` | `businessDays`, ISO `P2D` | `for` or `until` (`WaitNode`), read by strtotime: `2 weekdays` |
| `openregister.send-notification` | `to` | `recipients`, `message` (`SendNotificationNode`) |
| `openregister.link-object` | no `handoff` | `register`, `schema`, `relation`, `data`, `handoff` (`LinkObjectNode`) |
| `openregister.trigger-schedule` | no `runAs` | `cron`, `runAs` (`TriggerScheduleNode`) |

Run-time step templates (`{{ assignee }}`) are written `{{runtime:assignee}}`: the set fills every placeholder itself, and OpenRegister turns this one into the flow's template (openregister#12914). `openregister.iterate` steps go (it is a paging loop); the read before them fans out. The Woo hand-over runs `pipelinq.convert-to-woo-request`.

No code changes in pipelinq; the example set is configuration, plus one unit test.

## Impact

- The Zuiddrecht demo gets its flows (PqFlow, PqFlowRun boards) after a fresh install.
- A test asserts every flow in the example set passes the publish gate's key check, so a later contract change shows up in pipelinq's own suite.
