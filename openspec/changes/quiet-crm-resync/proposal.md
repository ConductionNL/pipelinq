# Proposal: a quiet CRM resync notifies nobody

## Why
integriq's CRM sync writes Jira issues as pipelinq leads and tickets. A resync writes all of them again. OpenRegister now lets a flow run declare `suppressEvents` (openregister#20690); its object events then report `isQuiet()`. Three pipelinq listeners tell a person something on those events and did not know about the flag.

## What changes
A quiet object event is ignored by:
- `ObjectEventListener`: no assignment, stage or won/lost notification and no activity entry;
- `SurveyDispatchListener`: no survey invitation for a ticket the resync re-imports as completed;
- `QuestionAnsweredListener`: no answer notice to the resident.

The flag is read by method (`QuietWrite`), so on an OpenRegister without it nothing changes.

## Not in this change
- `SlaObjectUpdatedListener` recomputes SLA status (data) and escalates on a breach in the same deferred job; splitting the two needs the flag carried into the job. Left for a follow-up.
- `TaskAssignedListener`, `QuoteNotificationListener`, `SubmittedLeadListener`, `EventCancelledListener` and `BerichtenboxZaakStatusListener` act on objects no integriq resync writes.
