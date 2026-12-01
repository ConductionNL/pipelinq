# organisation-page Specification

## Purpose
The organisation page: an organisation client shown through the library's shared `cn:organisation-detail` page over the registered-organisation profile, with Pipelinq's own contact moments and Log contact added.

## Requirements

### Requirement: An organisation client has the shared organisation page

Pipelinq SHALL serve the organisation page as an instance of the library's `cn:organisation-detail` over `client`,
adding only its contact moments card and tab, Log contact and a link back to the client record. The client page of an
organisation SHALL link to it.

#### Scenario: a KCC agent opens the company page from the client

- **GIVEN** a client of type organization
- **WHEN** the agent chooses "Organisation page"
- **THEN** the organisation page opens with the key facts, establishments, officers and contact moments of that client
- @e2e exclude {needs the kvk example set data and a nextcloud-vue release; checked live after both land}
