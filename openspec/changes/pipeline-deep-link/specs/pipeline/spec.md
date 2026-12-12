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
