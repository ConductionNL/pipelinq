# organisation-page Specification

## Purpose
The organisation page: an organisation client shown through the library's shared `cn:organisation-detail` page over the registered-organisation profile, with Pipelinq's own contact moments and Log contact added.

## Requirements

### Requirement: An organisation client has the shared organisation page

Pipelinq SHALL serve the organisation page as an instance of the library's `cn:organisation-detail` over `client`,
adding only its contact moments card and tab, Log contact and a link back to the client record. The client page of an
organisation SHALL link to it.

#### Scenario: a KCC agent opens the company page from the client
@e2e exclude covered by organisationRegisterProfile.spec.js::instantiates the library organisation page over the client, organisationRegisterProfile.spec.js::adds only the contact moments, as a side card and a tab and organisationRegisterProfile.spec.js::is reached from the client page of an organisation (vitest): the client page of an organisation carries the Organisation page action to /organisations/{objectId}, the page is the library's cn:organisation-detail over the client with the registered-organisation profile (establishments, officers) declared on the schema, and only the contact moments card and tab are added; seen failing with the link target changed. The key facts, establishments and officers are drawn by the library template, tested in nextcloud-vue.

- **GIVEN** a client of type organization
- **WHEN** the agent chooses "Organisation page"
- **THEN** the organisation page opens with the key facts, establishments, officers and contact moments of that client
