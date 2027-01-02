## ADDED Requirements

### Requirement: A link opens the board on the pipeline it names (REQ-PDL-001)

The pipeline board SHALL read the `pipeline` query parameter of its address. The value SHALL match a pipeline's id first, then its slug: the object's own slug, or its title as a slug (lower case, accents dropped, other characters one hyphen). A match SHALL open the board on that pipeline instead of the one it opens with by itself. A value that matches nothing SHALL open the board as it opens by itself.

#### Scenario: A link names the pipeline by its id

- **GIVEN** the pipelines Sales Pipeline and Uitbreidingen bij klanten
- **WHEN** a user opens `/pipeline?pipeline=<the id of Uitbreidingen bij klanten>`
- **THEN** the board shows Uitbreidingen bij klanten

#### Scenario: A link names the pipeline by its slug

- **GIVEN** the pipeline Uitbreidingen bij klanten, created by an example set with an id no other app knows
- **WHEN** a user follows the dashboard's link to `/pipeline?pipeline=uitbreidingen-bij-klanten`
- **THEN** the board shows Uitbreidingen bij klanten

#### Scenario: A link names no pipeline that exists

- **WHEN** a user opens `/pipeline?pipeline=bestaat-niet`
- **THEN** the board opens where the open leads are, as without the parameter

### Requirement: A pipeline can carry a stable slug for links (REQ-PDL-002)

A pipeline SHALL accept an optional `slug`: lower case letters, digits and hyphens. A link that names this slug SHALL open the board on that pipeline, also after its title changes. The Conduction example set SHALL give the pipeline Uitbreidingen bij klanten the slug `uitbreidingen-bij-klanten`, the value the Conduction dashboard's Mijn leads card links to.

#### Scenario: The dashboard links to the example set's pipeline

- **GIVEN** the Conduction example set is installed
- **WHEN** a user clicks Pijplijn Uitbreidingen on the Mijn leads card, a link to `/apps/pipelinq/pipeline?pipeline=uitbreidingen-bij-klanten`
- **THEN** the board shows Uitbreidingen bij klanten

#### Scenario: The link survives a new title

- **GIVEN** the pipeline with slug `uitbreidingen-bij-klanten` is renamed to Uitbreidingen 2027
- **WHEN** a user opens `/pipeline?pipeline=uitbreidingen-bij-klanten`
- **THEN** the board shows Uitbreidingen 2027
