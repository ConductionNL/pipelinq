# Tasks

- [x] 1.1 Resolve the name in pipelinq from the subject reference through its client contacts: `portalSubject` on the contact schema, looked up in `PortalTicketApproval`, falling back to the request's reporter.
- [x] 1.2 Fill `reporterName` on the approval message in `PortalTicketApproval::approvalMessage()`.
- [x] 1.3 Tests: `PortalTicketApprovalTest` (linked contact, another client's contact, no name, no subject) and `PortalOwnTicketActionTest` (the subject reaches the step).
