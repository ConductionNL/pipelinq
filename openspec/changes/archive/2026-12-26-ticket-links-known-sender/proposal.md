# A support ticket from a known sender is linked to its contact and client

## Why

Ruben, 18 December 2026: mail to support@conduction.nl creates a ticket, and the client follows that ticket in its portal (Mijn Conduction) and starts new ones there. A portal shows a client only the tickets linked to that client. On 19 December the website support form (`website-support`) created a ticket with `client: null`, although the sender's address belongs to an existing contact of an existing client, so the client never saw it.

## What changes

- `TicketSenderParties` resolves a sender's address to the one contact with exactly that address (case-insensitive) and that contact's client. Two contacts with one address link nothing and are logged. An unknown sender links nothing and creates nothing: staff link it later.
- `SubmittedTicketListener` (ObjectCreatingEvent, ticket schema) sets `contact` and `client` on a new ticket with a `reporterEmail`, before it is stored, keeping a value the ticket already names. The reporter fields stay as they are.
- `MailIntakeService` names the sender's contact and that contact's client the same way. A client whose own address, or else whose corporate domain, is the sender's still names the client when no contact does (REQ-ITQ-003 unchanged).
