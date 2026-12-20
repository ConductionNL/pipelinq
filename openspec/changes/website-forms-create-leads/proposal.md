# Website contact and partner forms create leads

## Why

Ruben, 18 December 2026 (supersedes decision 179 for these forms): the contact, demo and partner forms on conduction.nl and commonground.nu land as leads in Pipelinq. The support form stays a ticket, as do mails to support@. Until now all three shipped web forms (`website-contact`, `website-partner`, `website-support`) created a ticket with reporter fields.

## What changes

- The shipped `website-contact` and `website-partner` forms create a lead. They map the visitor onto the lead's `submitterName`, `submitterEmail`, `submitterPhone` (new) and `submitterOrganisation`; the existing lead listener (`SubmittedLeadIntake`) matches or creates the contact by email and the client by organisation name, with its Nextcloud contact.
- A lead write gets the default lead pipeline at submit time when its form fixes none (`LeadFormWrites`), because OpenRegister checks `pipeline` before any listener runs.
- A repair step (`MoveWebsiteFormsToLeads`) moves an installation's published forms to a lead only while they still equal the shipped ticket defaults. A customised form is never touched.
- `website-support` is unchanged. The website's EnquiryForm needs no change (same endpoint and `source`).
- Held contact enquiries drained after the change land as leads.
- A repair step (`EnsureSystemAccountAddressBook`, also on install) gives the disabled `pipelinq-system` account a default address book. The submit runs as that account, and the contact card of the lead's contact is written to the active account's first writable address book; without one, the lead stayed without its contact (found in the live check).
