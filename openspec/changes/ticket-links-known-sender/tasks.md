## Tasks

- [x] `TicketSenderParties`: exact address, one contact, its client; shared address and unknown sender link nothing
- [x] `SubmittedTicketListener` on the ticket's ObjectCreatingEvent, registered in `IntakeListenerRegistrar`
- [x] `MailIntakeService` uses the contact's own client before the domain fallback
- [x] Unit tests: web-form and mail ticket with a known sender, an unknown sender, two contacts with one address
- [ ] Live NC35 check of both paths
- [ ] Beta release (coordinator)
