# A death registered in the BRP marks the contact and stops automated messages

## Why

REQ-BSN-008-03 asks that a death reported by the BRP mutation feed marks the contact, stops automated messages and deletes the person's record after a configurable period. The webhook listener only invalidated the cache, so letters and reminders could still go to a person who had died.

## What changes

- The BRP mutation webhook reads a date of death (`datumOverlijden`, or `overlijden.datum` as in the HaalCentraal BRP API) and hands it to `BrpDeathRecorder`.
- `BrpDeathRecorder` sets `deceasedOn` and `doNotContact: true` on every contact linked to the person, and gives the cached BRP person a `retentionTo` of the death date plus `brp.deceased_retention_days` (default 365).
- The contact schema gets a `deceasedOn` date (contact 1.4.0).
- `ComplianceService::permitsSend` refuses every send, promotional or service, to a contact with `deceasedOn`, with reason `deceased`.
- When `BrpRetentionJob` deletes such a person, it deletes the linked deceased contact instead of resetting it.

## Out of scope

Records that point at the contact (tickets, leads, consent records) keep their pointer; deleting or pseudonymising those is a follow-up.
