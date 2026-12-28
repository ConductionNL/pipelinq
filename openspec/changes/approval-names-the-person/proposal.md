# An agreement given in the portal names who gave it

## Why
When a client chooses "Akkoord geven" on a request in the portal, pipelinq files an approval message under the request. That message records the moment but not the person, so the operator sees that someone agreed and not who. stackiq reads `reporterName` from that message into a maintenance window's `agreedBy` (stackiq#3250), which stays empty today.

## What changes
- The contact schema gets `portalSubject`: the portal subject reference of the portal account linked to that contact person.
- The approval route passes the assertion's subject reference (`sub`) down to `PortalTicketApproval`.
- The approval message carries `reporterName`: the name of the client's contact whose `portalSubject` is the caller's subject reference, else the request's reporter, else no name. A contact of another client never names the agreement.

Decided by Ruben on 27 Dec 2026 (pipelinq#6013): store the subject reference on the contact and look the name up by it, falling back to the request's reporter. Portaliq's assertion stays as it is; no display-name claim is added.

## Out of scope
- Writing `portalSubject` when a portal account is linked to a contact person. Until that lands the reporter fallback names the agreement. Follow-up story: see pipelinq#6013's progress comment.
