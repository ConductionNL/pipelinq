## 1. Form
- [x] 1.1 Ship a `demo-access` webForm next to `website-contact` and `website-partner` (lead destination, submitter mapping, fixed source and demo marker)
- [x] 1.2 Check the form with the publish check in a test

## 2. Intake
- [x] 2.1 A server-side submit (no browser Origin header) is accepted and the Idempotency-Key reaches OpenRegister (covered by a test; the controller already answers without CORS headers when no Origin is sent)

## 3. Tests and docs
- [x] 3.1 Unit tests for the lead the form creates and for the refusal without an email address
- [x] 3.2 Document the form in docs/Features/website-enquiry.md
- [ ] 3.3 After release: publish the form on cloud.conduction.nl and send one test submit
