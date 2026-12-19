## Tasks

- [x] `TicketSenderParties`: exact address, one contact, its client; shared address and unknown sender link nothing
- [x] `SubmittedTicketListener` on the ticket's ObjectCreatingEvent, registered in `IntakeListenerRegistrar`
- [x] `MailIntakeService` uses the contact's own client before the domain fallback
- [x] Unit tests: web-form and mail ticket with a known sender, an unknown sender, two contacts with one address
- [x] Live NC35 check of both paths: website-support submit from a known contact (other casing) names contact + client, unknown sender and a shared address link nothing (shared one logged), no contact created; MailIntakeService sender resolution through the real container gives the same three results
- [ ] Beta release (coordinator)
