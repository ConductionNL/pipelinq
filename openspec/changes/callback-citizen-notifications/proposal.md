# The citizen hears about their callback request

## Why
callback-management's "Citizen Status Notification" (V1) was never built: a citizen who asked to
be called back hears nothing until the phone rings, and nothing when a call misses them. The
requirement asks for a message when the callback is scheduled, when an attempt does not reach
them, and when it is done, without internal details.

## What
- Three e-mail rules on `crmTask`, declared in the register (`x-openregister-notifications`,
  ADR-031), no dispatch code: `callbackScheduledCitizen` (created callback request),
  `callbackAttemptedCitizen` (an unsuccessful attempt is logged), `callbackCompletedCitizen`
  (a callback request is completed).
- The address is the client's, read through `clientId.email` (OpenRegister REQ-ERO-007), so
  every mail carries integriq's unsubscribe link and leaves a history row.
- The rules ship switched off. A municipality turns them on in OpenRegister's notification
  settings after it checked the texts (office hours, phone number).
- `CallbackService::addAttempt` also writes `lastAttemptAt` and `lastAttemptResult`: a rule
  cannot watch an array, so the attempted rule watches these.

## Depends on
openregister#16930: a `filter` on an `updated` trigger. Without it the completed rule would also
fire on follow-up tasks and information requests; the rules are off by default until then.

## Out of scope (open tasks)
- MijnOverheid as a second channel (no OpenRegister channel exists for it).
- The reference number in the message (needs the object's uuid as a template placeholder).
- A satisfaction survey link on completion (customer-satisfaction invitations).
