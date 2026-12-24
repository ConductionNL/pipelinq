# Design

## Configuration, not code
The rules are register configuration on `crmTask` in fragment
`99-...-callback-citizen-notifications.json`. Pipelinq sends nothing itself.

## Which address
The task's `clientId` is a reference to `client` (`$ref: client`). The rule's recipient is
`{kind: email, field: clientId.email}`: OpenRegister follows the reference as the system,
refuses a client of another organisation, and asks integriq about opt-out first. A task without a
client, or a client without an e-mail address, sends nothing and leaves a `no-reference` row.

## Telling the kinds apart
`crmTask` holds callback requests, follow-up tasks and information requests. The created rule
filters on `type == callbackRequest`. The completed rule is an `updated` rule
(`status` equals `completed`) with the same filter: that filter on an updated trigger is what
openregister#16930 adds.

## The attempted moment
An attempt is an entry in the `attempts` array, which a trigger condition cannot compare.
`addAttempt` keeps the latest attempt's `timestamp` and `result` as `lastAttemptAt` and
`lastAttemptResult`. The rule fires when `lastAttemptAt` changes and `lastAttemptResult` is one
of the unsuccessful results (`niet_bereikbaar`, `niet_bereikt`, `geen_gehoor`, `voicemail`), the
same list `CallbackService` counts toward its threshold. Only callback attempts set these fields.

## No internal details
The messages use `{{preferredTimeSlot}}` only. They never name the agent, group, priority,
description or the agent's result text. A test pins this.

## Off by default
A message to a citizen is the municipality's voice: the texts point to "our website" for the phone
number and opening hours. The rules ship with `enabled: false`.
