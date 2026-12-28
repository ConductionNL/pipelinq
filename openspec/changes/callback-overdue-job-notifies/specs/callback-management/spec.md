## MODIFIED Requirements

### Requirement: Callback Overdue Check Job

The system MUST provide a `CallbackOverdueJob` background job that checks for overdue callbacks and sends reminder notifications.

#### Scenario: Detect overdue callbacks

- **WHEN** the job runs on its 15-minute interval
- **THEN** it MUST query OpenRegister for tasks with type `callbackRequest`, status in [`open`, `in_progress`], and deadline in the past
- AND for each overdue task, it MUST send a notification to the assignee (or group members) via NotificationService

#### Scenario: Skip already-notified tasks

- **WHEN** the job finds an overdue callback that was already notified in the current 24-hour window
- **THEN** it MUST NOT send a duplicate notification
- AND tracking of notification timestamps MUST use IAppConfig with key pattern `callback_notified_{taskId}`
