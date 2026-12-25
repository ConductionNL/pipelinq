---
status: done
---

## Purpose

Run the periodic background jobs that keep task state current without user interaction: a TimedJob that expires tasks past their deadline (status → "verlopen") and deadline-escalation notifications. These run in PHP cron with no UI surface and are covered by PHPUnit.

The deadline sweep is owned by `ScheduledTaskJob` (registered in `appinfo/info.xml`), which delegates to `ScheduledTaskService::processScheduledTasks()`. A separate `TaskExpiryJob` was registered historically but its `run()` only logged — it never expired anything — and it was removed in `money-and-bridge-fixes` (2026-07-16) in favour of the path that actually runs.

## Requirements

@e2e exclude backend background job — task expiry TimedJob runs in PHP cron; no UI surface; covered by PHPUnit

### Requirement: Task Expiry Background Job

The system MUST run a periodic background job that detects tasks past their deadline and updates their status to "verlopen".

**Feature tier**: MVP
**Nextcloud OCP**: OCP\BackgroundJob\TimedJob

#### Scenario: Auto-expire tasks overdue beyond the expiry cut

- **GIVEN** the expiry cut is the admin setting `task_expiry.escalation_threshold_seconds`, or 4 hours (14400 seconds) when that setting is unset or not a non-negative number
- **WHEN** `ScheduledTaskJob` runs and `ScheduledTaskService::processScheduledTasks()` finds an open or in-progress task whose deadline is further in the past than the expiry cut
- **THEN** the task status MUST be changed to "verlopen"
- AND an `expired` attempt MUST be appended to the task's `attempts` trail (system-generated, not user-initiated)
- AND an escalation notification MUST be sent to the assignee and to the members of the escalation group, as described under Deadline Escalation Notifications

#### Scenario: Warn on tasks due within the expiry cut

- **WHEN** an open task's deadline is in the past but within the expiry cut
- **THEN** the task status MUST be changed to "in_behandeling"
- AND a `notified` attempt MUST be appended
- AND a reminder notification MUST be sent to the assignee

#### Scenario: Leave an in-progress task alone until it passes the cut

- **WHEN** an in-progress task's deadline is in the past but within the expiry cut
- **THEN** the task MUST NOT be changed
- AND the system MUST NOT append an attempt, and the assignee MUST NOT get a repeat notification

#### Scenario: Background job registration

- **WHEN** the Pipelinq app is installed or updated
- **THEN** `ScheduledTaskJob` MUST be registered in `appinfo/info.xml` under `<background-jobs>`
- AND the job MUST implement `OCP\BackgroundJob\TimedJob` with a 5-minute interval (300 seconds)
- AND no background job MAY be registered whose `run()` performs no work

---

### Requirement: Deadline Escalation Notifications

The system MUST send escalation notifications when task deadlines are approaching.

**Feature tier**: MVP

#### Scenario: Approaching deadline warning

- **WHEN** `ScheduledTaskService::processScheduledTasks()` finds an open task whose deadline is in the past but within the expiry cut
- **THEN** the system MUST send a reminder notification to the assignee via NotificationService
- AND the notification MUST include the task subject and deadline
- AND the notification MUST be skipped when the task has no assignee

#### Scenario: Expired task escalation

- **WHEN** a task status changes to "verlopen" via the background job
- **THEN** the system MUST send an escalation notification via `NotificationService::notifyTaskExpired()` to the assignee and to every member of the group named in the admin setting `task_expiry.escalation_group`
- AND each user MUST receive the notification once, also when the assignee is a member of that group
- AND the notification MUST indicate that the task has expired and requires attention
- AND a notification failure MUST be logged and swallowed so it never aborts the batch run

#### Scenario: Expired task without an escalation group

- **WHEN** a task status changes to "verlopen" via the background job and `task_expiry.escalation_group` is empty or names a group that does not exist
- **THEN** the escalation notification MUST be sent to the assignee only
- AND the system MUST NOT send a notification when the task also has no assignee

### Requirement: Background job execution — documented operations

The scheduled CRM background jobs implemented in this app MUST provide the operations enumerated in this change's tasks.md (for example `run`, `run`). Each listed method realises an observable part of scheduled CRM background jobs and MUST behave as implemented in the current codebase.

**Feature tier**: V1

#### Scenario: Documented operations are available for background job execution

- GIVEN the backend service/controller is loaded
- WHEN a caller invokes one of the documented operations for scheduled CRM background jobs
- THEN the operation MUST execute and return a result consistent with the current implementation

---

### Requirement: Background job execution — results derived from current CRM state

Operations for scheduled CRM background jobs MUST read their inputs from the relevant CRM entities/configuration and compute results from that live state (no hard-coded or stubbed responses). Derivations such as formatting, aggregation, filtering and validation MUST reflect the data present at call time.

**Feature tier**: V1

#### Scenario: Results reflect live state for background job execution

- GIVEN CRM data backing scheduled CRM background jobs
- WHEN a documented operation runs
- THEN its output MUST be derived from that data
- AND it MUST change when the underlying data changes

---

### Requirement: Background job execution — defensive handling of absent or invalid input

Operations for scheduled CRM background jobs MUST tolerate missing, empty, or malformed input without throwing unhandled errors — returning empty or default results, or surfacing a validation outcome as implemented, rather than crashing the surrounding flow.

**Feature tier**: V1

#### Scenario: Missing input does not crash the flow for background job execution

- GIVEN an operation for scheduled CRM background jobs is called with absent or invalid input
- WHEN it executes
- THEN it MUST return a safe default or a validation result
- AND it MUST NOT raise an unhandled exception

### Requirement: Task validation and deadlines — documented operations

The task validation and deadline calculation implemented in this app MUST provide the operations enumerated in this change's tasks.md (for example `calculateDeadline`, `getDefaultDeadline`, `validateTask`). Each listed method realises an observable part of task validation and deadline calculation and MUST behave as implemented in the current codebase.

**Feature tier**: V1

#### Scenario: Documented operations are available for task validation and deadlines

- GIVEN the backend service/controller is loaded
- WHEN a caller invokes one of the documented operations for task validation and deadline calculation
- THEN the operation MUST execute and return a result consistent with the current implementation

---

### Requirement: Task validation and deadlines — results derived from current CRM state

Operations for task validation and deadline calculation MUST read their inputs from the relevant CRM entities/configuration and compute results from that live state (no hard-coded or stubbed responses). Derivations such as formatting, aggregation, filtering and validation MUST reflect the data present at call time.

**Feature tier**: V1

#### Scenario: Results reflect live state for task validation and deadlines

- GIVEN CRM data backing task validation and deadline calculation
- WHEN a documented operation runs
- THEN its output MUST be derived from that data
- AND it MUST change when the underlying data changes

---

### Requirement: Task validation and deadlines — defensive handling of absent or invalid input

Operations for task validation and deadline calculation MUST tolerate missing, empty, or malformed input without throwing unhandled errors — returning empty or default results, or surfacing a validation outcome as implemented, rather than crashing the surrounding flow.

**Feature tier**: V1

#### Scenario: Missing input does not crash the flow for task validation and deadlines

- GIVEN an operation for task validation and deadline calculation is called with absent or invalid input
- WHEN it executes
- THEN it MUST return a safe default or a validation result
- AND it MUST NOT raise an unhandled exception

### Requirement: A task with a repeat schedule comes back on that schedule

The system SHALL let a user give a task a repeat schedule and SHALL create the next occurrence each time the schedule comes due.

#### Scenario: A weekly task

- GIVEN a task set to repeat every Monday
- WHEN the scheduled task job runs on the next Monday
- THEN a new open task with the same title and assignee exists, due that Monday
@e2e exclude covered by TaskRecurrenceTest::testAWeeklyTaskComesBackDueThisMonday (phpunit): run on Monday 23 November saves a new open task with the same subject and assignee, repeat weekly, due 2026-11-23T09:00

### Requirement: Slow work runs as a background job, not in the user's request

The system SHALL run long-running work, such as deadline sweeps, recalculations and exports, as a Nextcloud background job outside the user's request.

#### Scenario: The deadline sweep runs on cron

- GIVEN open tickets with SLA deadlines
- WHEN the Nextcloud cron runs
- THEN the SLA deadline sweep job checks the deadlines
- AND no user waits on a page while it runs
