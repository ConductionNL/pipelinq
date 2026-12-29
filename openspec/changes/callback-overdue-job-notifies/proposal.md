# The overdue callback job notifies for overdue callbacks

## Why
`CallbackOverdueJob::run()` only logged "starting" and "completed". The spec says it reminds the assignee of a callback
past its deadline, so a terugbelverzoek that nobody picked up went unnoticed.

## What changes
- The job reads the callback tasks through OpenRegister's object service and, for each open or in-progress task whose
  deadline has passed, notifies the assignee, or the members of the assignee group, with the `task_expired` notice.
- A task already notified within 24 hours (`callback_notified_{taskId}`) gets no second notice.
- The scenario text names the real task type (`callbackRequest`) and status (`in_progress`).

Story: ConductionNL/pipelinq#6218. Spec: `specs/callback-management/spec.md`.
