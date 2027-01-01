## ADDED Requirements

### Requirement: A demo access request becomes a lead

Pipelinq SHALL ship a published `demo-access` website form whose destination is `lead`. It SHALL map the
submitter's name, email address and organisation onto the lead's submitter properties, the reason onto
the lead's description and the role onto its notes, and SHALL fix the lead's status to `open`, its source
to `demo-access` and its category to `Zuiddrecht demo`. An email address SHALL be required. The form SHALL
take a server-side submit from another site, with an `Idempotency-Key`, as it takes a browser submit.

#### Scenario: A demo access request creates a lead
- **GIVEN** the published `demo-access` form
- **WHEN** it is submitted with a name, an email address, an organisation, a role and a short reason
- **THEN** a lead is created with status `open`, source `demo-access`, category `Zuiddrecht demo`, the reason as description and the default lead pipeline
- **AND** the lead names the contact with that email address (matched, or created when none matches) and the client with that organisation name
- @e2e exclude covered by WebFormIntakeServiceTest::testADemoAccessRequestCreatesALead and WebFormBindingCheckTest::testTheShippedDemoAccessFormPassesThePublishCheck (phpunit)

#### Scenario: The form takes a server-side submit from another site
- **GIVEN** a submit from the portaliq instance of the demo, a server-side POST to `/api/web-forms/demo-access/submit` with an Idempotency-Key
- **WHEN** it is posted
- **THEN** it answers 201 with id, reference and receivedAt, and a second post with the same key returns the same answer and creates no second lead
- @e2e exclude covered by WebFormIntakeServiceTest::testADemoAccessRequestCreatesALead (the key reaches OpenRegister, which repeats the first answer) and WebFormControllerTest (no Origin header, no CORS headers)

#### Scenario: Spam is refused as for the other website forms
- **GIVEN** a submit with the honeypot filled, an empty submit, or more than the rate limit from one address
- **THEN** it is refused as the website-enquiry-intake requirements describe, and nothing is stored
- @e2e exclude covered by WebFormIntakeServiceTest::testFilledHoneypotStoresNothing, testADemoAccessRequestWithoutAnEmailAddressIsRefused and the endpoint's AnonRateLimit (phpunit)

#### Scenario: Sales hears about it
- **GIVEN** a new `demo-access` lead
- **THEN** the lead's owner or the sales group gets the normal new-lead notification
- @e2e exclude the lead is created through the same destination as every website lead, so the existing new-lead notification applies unchanged
