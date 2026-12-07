## MODIFIED Requirements

### Requirement: The Templates Form Lets a Marketer Pick Articles

The campaign template form SHALL let a marketer choose and order published portaliq articles, each linking to the article in portaliq, and SHALL make the `{{articles}}` marker easy to place. Picking articles for a body without the marker SHALL warn and still save. Without portaliq the picker SHALL say articles are written there and offer no choices.

#### Scenario: A marketer picks two articles for a template

- **GIVEN** two published articles in portaliq
- **WHEN** a marketer opens a campaign template, picks both and saves
- **THEN** the template SHALL be stored with both portaliq article ids in the chosen order

#### Scenario: Picking articles for a body without the marker warns the marketer

- **GIVEN** a campaign template whose body carries no `{{articles}}` marker
- **WHEN** a marketer picks an article
- **THEN** the form SHALL warn that the articles will not appear until the marker is placed
- **AND** saving SHALL still succeed

#### Scenario: The blast preview shows the embedded articles

- **GIVEN** a campaign template naming two portaliq articles and carrying the marker
- **WHEN** a marketer previews a blast built on that template
- **THEN** the preview SHALL show both articles' titles and summaries where the marker stood

## ADDED Requirements

### Requirement: The Marketing menu no longer carries Articles

pipelinq SHALL NOT offer an Articles page, an article editor or an Articles card on the Modules page. The addresses `/articles` and `/articles/:id` SHALL redirect to portaliq's Articles page and to the same article there when portaliq is installed.

#### Scenario: An old article link opens the article in portaliq

- **GIVEN** an article that moved to portaliq
- **WHEN** a marketer opens its old pipelinq address
- **THEN** the browser SHALL land on that article in portaliq
