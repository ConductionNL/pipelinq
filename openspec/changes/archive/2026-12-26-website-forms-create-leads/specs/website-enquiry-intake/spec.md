## ADDED Requirements

### Requirement: The contact and partner website forms create a lead with its contact and client

The shipped `website-contact` and `website-partner` forms SHALL name `lead` as their destination and map the visitor onto the lead's submitter properties (`submitterName`, `submitterEmail`, `submitterPhone`, `submitterOrganisation`), so the lead listener matches or creates the contact by email address and the client by organisation name. The default lead pipeline SHALL be fixed on the lead when the form fixes none. The shipped `website-support` form SHALL keep creating a ticket.

#### Scenario: A contact form creates a lead with its contact
- **WHEN** a visitor submits `website-contact` with a name, an email address, an organisation and a message
- **THEN** a lead is created with status `open`, source `website-contact`, the message as description and the default lead pipeline
- **AND** the lead names the contact with that email address (matched, or created when none matches) and the client with that organisation name

#### Scenario: A support form still creates a ticket
@e2e exclude covered by tests/Unit/Service/WebForm/WebFormIntakeServiceTest.php::testSupportFormCreatesATicket (phpunit, run green locally)
- **WHEN** a visitor submits `website-support`
- **THEN** a ticket is created with the reporter fields, as before

#### Scenario: A repeated submit is the same submit
- **WHEN** a submit is sent twice with the same Idempotency-Key
- **THEN** one lead exists and the second answer is the first one's

### Requirement: Only untouched shipped forms move from a ticket to a lead

The repair step SHALL change a published `website-contact` or `website-partner` form to the lead destination only while its destination, mapping, fixed values, fallbacks and required-one-of list still equal the ticket form that shipped. A form that differs in any of them SHALL be left as it is, and a second run SHALL change nothing.

#### Scenario: A customised form is left alone
@e2e exclude covered by tests/Unit/Service/WebForm/WebFormLeadFormsTest.php::testACustomisedFormIsLeftAlone (phpunit, data set 'another fixed value' among others; run green locally)
- **WHEN** an administrator added a fixed value to `website-contact` before the upgrade
- **THEN** the repair step does not change that form
