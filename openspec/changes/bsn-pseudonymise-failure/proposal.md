# A failed BSN pseudonymisation stops the erasure

`BsnAuditService::pseudonymise()` caught every error and returned 0, and returned 0 when no `brp.pseudonym_secret` was set. The audit hash is an unsalted SHA-256 of a nine-digit BSN, which is easy to reverse, so an erasure could report success while the audit trail still identified the citizen.

## What changes
- `pseudonymise()` logs a failure and rethrows it. A missing secret throws, naming `brp.pseudonym_secret`.
- `BsnAuditServiceInterface::assertPseudonymisable()` refuses a missing secret. `BsnErasure::erase()` calls it first, so nothing is deleted when the audit trail could not be pseudonymised afterwards.
- `DataDeletionService::eraseBsnData()` keeps logging the failure and logs no completed line; its exception message now says the erasure is not complete and why.

Story: ConductionNL/pipelinq#6429.
