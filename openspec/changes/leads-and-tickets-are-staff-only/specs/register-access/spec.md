## ADDED Requirements

### Requirement: Leads and tickets are readable by staff only

The shipped register SHALL grant read, update and delete on `lead` and `ticket` to the configured staff group and the pipelinq system account only, never to `authenticated`. The staff group SHALL be `sales` plus the configured CRM group that RegisterAccessSync writes. `create` on `lead` SHALL keep `public` for the website forms. A portal account SHALL read the tickets of its own client organisation and no ticket of another organisation, and SHALL read no leads.

#### Scenario: A portal account cannot read leads
- **GIVEN** pipelinq installed with its shipped register and a signed-in portal (client) account
- **WHEN** that account lists or fetches `pipelinq/lead` or `pipelinq/ticket` objects through OpenRegister's API
- **THEN** it gets no leads, and no tickets of another organisation

#### Scenario: A customer sees their own tickets
- **GIVEN** a signed-in portal (client) account whose contact belongs to client organisation A
- **WHEN** it opens its tickets (the portal's "my tickets" view and the API behind it)
- **THEN** it reads every ticket of its own organisation A, and never a ticket of organisation B

#### Scenario: Staff keep full access
- **GIVEN** a staff member in pipelinq's staff group
- **WHEN** they open leads and tickets
- **THEN** read, update and delete work as before

#### Scenario: Website forms still create leads
- **GIVEN** the public web forms (website-contact, website-partner, website-support, demo-access)
- **WHEN** a visitor submits one
- **THEN** the lead or ticket is still created (`create` keeps `public`)

#### Scenario: An update does not reopen it
- **GIVEN** an instance where the rights were narrowed by hand
- **WHEN** pipelinq is updated and its register re-imported
- **THEN** read, update and delete are not granted to `authenticated` again
