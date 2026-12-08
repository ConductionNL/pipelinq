# sla-engine-and-escalation Delta: request-term-note

**Scope**: New request names the answer term the chosen kind gets before the ticket is saved (board PqNewRequest).

## ADDED Requirements

### Requirement: New request names the term the kind gets (REQ-RTN-001)

The system MUST answer `GET /api/sla/term?type=<kind>` for CRM staff with the SLA policy a new ticket of that kind would match now and the due instant of its answer target (resolution, else first response, else acknowledgement), computed as the engine computes a new ticket's deadlines, or `term: null` when the kind is not tracked by policy or no policy matches. New request MUST show that term in words under the form, with working days on a business calendar and the due day, and MUST read it again when the kind changes. Without a term, New request MUST keep its general sentence.

#### Scenario: New request names a request's term

- **GIVEN** an active SLA policy for requests whose resolution target is two business days
- **WHEN** an agent opens New request with the kind Request
- **THEN** the note under the form says the request is answered within 2 working days and names the due day

#### Scenario: A kind without a policy term

- **WHEN** the agent switches the kind to Complaint
- **THEN** the note says in general that the deadline follows from the kind of ticket and its service level
