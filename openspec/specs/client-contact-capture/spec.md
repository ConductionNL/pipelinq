# client-contact-capture Specification

## Purpose

A user turns pasted text or a photo of a business card into a prefilled
contact form and saves it after checking. From pipelinq matrix rows
`clients-smart-paste` and `clients-business-card-scan`.

## Requirements

### Requirement: Pasted text becomes proposed contact fields (REQ-CCC-001)

The Clients and Contacts lists SHALL offer Paste or scan. Pasted text SHALL be
split into proposed fields for name, organisation, job title, email, phone,
website, address and KvK number. Lines the system cannot place SHALL be shown
so the user can assign them. The system SHALL NOT save anything until the user
saves the create form.

#### Scenario: A sales rep pastes an email signature
@e2e exclude covered by ContactCaptureServiceTest::testAnEnglishSignatureWithHermiq and ::testADutchSignatureWithoutHermiq (phpunit): a pasted signature proposes the email, the phone in international format, and the name and job title; and by tests/vitest/contactCaptureModal.spec.js ("maps an unassigned line to job title, and Use these fields opens the contact create dialog prefilled", vitest): Use these fields opens the create dialog with those values and does not close or save. Breaking the phone normalisation or the choice of the first number fails 3 of 8 phpunit tests. That the contact list stays unchanged until Save is not asserted by a test of its own

- GIVEN a sales rep on the Contacts list with a signature holding a name, a job title, an email and a mobile number
- WHEN they choose Paste or scan, paste the signature and press Use these fields
- THEN the create form opens with the email, the phone in international format, the name and the job title filled in
- AND the contact list is unchanged until they press Save

#### Scenario: Without hermiq, unplaced lines are handed to the user
@e2e exclude covered by ContactCaptureServiceTest::testADutchSignatureWithoutHermiq (phpunit) and tests/vitest/contactCaptureModal.spec.js ("proposes fields for pasted text and lists the lines it could not place", vitest): without hermiq the rules fill the email, phone, website, address and KvK number, the name, job title and organisation lines come back as unassigned with `labelledBy: rules`, and the dialog lists them with a field picker; returning no unassigned lines fails it.

- GIVEN an instance without hermiq
- WHEN a sales rep pastes a signature
- THEN email and phone are filled in
- AND the name and job title lines are listed as unassigned with a field picker

### Requirement: A business card photo is read into the same fields (REQ-CCC-002)

The Paste or scan dialog SHALL accept a photo from the camera or a file when a
Nextcloud optical character recognition provider is available, SHALL pass the
recognised text through the same field proposal, and SHALL NOT keep the image.
Without a provider it SHALL say that photos cannot be read and keep the paste
option.

#### Scenario: A sales rep scans a card at a fair
@e2e exclude covered by tests/vitest/contactCaptureModal.spec.js ("offers a labelled camera input when photos can be read, and reads a chosen photo", vitest): a chosen photo is sent for reading and the recognised text fills the paste area and the email field; the same text goes through ContactCaptureServiceTest::testACardWithTheAddressOnOneLine (phpunit) for the address and email of a card. The phone and organisation of a scanned card are not asserted by a test yet

- GIVEN a sales rep on their phone on the Clients list, with a recognition provider installed
- WHEN they choose Paste or scan, take a photo of a business card and press Use these fields
- THEN the create form opens with the card's email, phone and organisation filled in

#### Scenario: No recognition provider
@e2e exclude covered by tests/vitest/contactCaptureModal.spec.js ("hides the photo input and says why when photos cannot be read", vitest): with no photo recognition available the dialog hides the photo input, says "Photos cannot be read on this server" and keeps the paste area; dropping the notice fails it. Asking the server whether a provider exists is a separate step this case takes as given.

- GIVEN an instance with no provider for `core:image2text:ocr`
- WHEN a user opens Paste or scan
- THEN the dialog says photos cannot be read on this server
- AND the paste area is available
