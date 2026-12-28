## ADDED Requirements

### Requirement: A client records the portal its people sign in to (REQ-CPA-001)

The client SHALL carry `portal`, the slug of a portaliq portal. Its choices SHALL be the portals
portaliq publishes, read at run time; with portaliq disabled the field SHALL be hidden.

#### Scenario: Pick the client's portal
- **GIVEN** portaliq publishes `mijn-conduction` and `mijn-commonground`
- **WHEN** a clerk edits client "Gemeente Zuiddrecht" and picks `mijn-commonground`
- **THEN** the client's `portal` is `mijn-commonground`

### Requirement: A clerk gives a contact a portal account from the client page (REQ-CPA-002)

On the client page each contact with an e-mail address SHALL offer "Portaalaccount aanmaken" when
the client names a portal and portaliq answers that portal available. It SHALL ask portaliq to
create the account for the contact on the client's portal with claim fields that link the contact
to its client, and SHALL say an invitation went to the address. Staff SHALL never see a password.

#### Scenario: Create the account
- **GIVEN** client "Gemeente Zuiddrecht" with portal `mijn-commonground` and contact Jan Bos `j.bos@zuiddrecht.example`
- **WHEN** the clerk presses "Portaalaccount aanmaken" on Jan's row and confirms
- **THEN** portaliq gets the contact, `mijn-commonground` and `j.bos@zuiddrecht.example`
- **AND** the row says "Uitgenodigd" and a toast says the invitation was sent to that address

#### Scenario: No portal on the client
- **GIVEN** a client without a portal
- **WHEN** the clerk opens its page
- **THEN** no contact row shows "Portaalaccount aanmaken"

### Requirement: Staff see the account's state and send the invitation again (REQ-CPA-003)

A contact row SHALL show the account's state from portaliq ("Uitgenodigd", "Actief"), and while it
is invited SHALL offer "Uitnodiging opnieuw sturen".

#### Scenario: Send it again
- **GIVEN** Jan's account is invited and he lost the mail
- **WHEN** the clerk presses "Uitnodiging opnieuw sturen"
- **THEN** portaliq mails a new link and a toast says so
