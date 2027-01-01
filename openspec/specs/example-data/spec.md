# example-data Specification

## Purpose
Makes the example records load cleanly on any instance. Every example record imports, user fields name an account that exists on the server, and reference records that only look like examples are marked as example data, so an administrator can try pipelinq on realistic records and remove them again.

## Requirements

### Requirement: Every example record imports

When the example records are loaded, every user field (`format: user`, `format: username` or a nextcloud-user reference) SHALL name an account that exists on the server. A value that is a real account SHALL stay. Any other value SHALL become the user who loads the examples, or SHALL be left out when nobody is signed in (the occ path). No example record SHALL be skipped for a user that does not exist.

#### Scenario: An administrator loads the examples
@e2e exclude covered by DemoRegisterImporterTest::testUserFieldsPointAtTheAdminWhoLoadsThem (phpunit): importing as admin points every one of the descriptor's 30+ user fields at admin, so no record carries a user that does not exist

- GIVEN a server whose only account is `admin`
- WHEN `admin` loads the example data from the setup wizard
- THEN every user field of every example record SHALL be `admin` or empty
- AND OpenRegister SHALL skip no record for a `format: user` mismatch


### Requirement: Example-looking reference records are example data

The skills "Vergunningen" and "WMO / Zorg", the SLA policy "Goud-tier klant-SLA" and the segment "Advice customers without a product" SHALL live in `pipelinq_example_register.json` with their slugs unchanged, and SHALL NOT be in the register descriptor or among the default skills. A fresh install that chose no example data SHALL NOT receive them. An existing install SHALL keep the stored records it already has.

#### Scenario: A fresh install without example data
@e2e exclude covered by RegisterCarriesNoExampleDataTest::testExampleLookingReferenceRecordsAreExampleDataOnly and DefaultSkillServiceTest::testAFreshInstallCreatesNoExampleSkills (phpunit): the four records sit only in pipelinq_example_register.json, and the default skills created on a fresh install exclude Vergunningen and WMO / Zorg.

- GIVEN a fresh install whose administrator chose "None" for example data
- WHEN the register is imported and the default skills are created
- THEN none of these four records SHALL exist


#### Scenario: Loading the example data
@e2e exclude covered by RegisterCarriesNoExampleDataTest::testExampleLookingReferenceRecordsAreExampleDataOnly and testEveryExampleRecordCanBeImported (phpunit): skill-vergunningen, skill-wmo-zorg, goud-tier-request-sla and segment-service-without-product sit in pipelinq_example_register.json under those slugs and names, and every example record can be imported; SetupControllerDemoDataTest::testLoadingExampleDataImportsTheExampleRecordsToo shows loading the example data runs that import.

- GIVEN the same install
- WHEN the administrator loads the example data
- THEN the four records SHALL arrive under their old slugs

### Requirement: The set fills the list boards

The Zuiddrecht set SHALL seed 23 bookings in the seven days from the install
day, 4 of them handled by Pieter and 3 awaiting a deposit, with the board's
rows first in time. It SHALL seed 5 journeys, 14 products (Club-app, basis as
a draft), 10 templates and 5 cash shifts.

#### Scenario: This week's bookings

- **GIVEN** the Zuiddrecht set installed today
- **WHEN** a user opens Appointments on This week
- **THEN** the count reads 23 and the first page shows the board's rows from today's 09:00 onward

### Requirement: pipelinq contributes its part of a cross-app story example set

The app SHALL ship `lib/Settings/example-sets/<set>.json` fragments in the format of OpenRegister's example-set loader, next to and independent of `pipelinq:demo:seed`. A fragment SHALL refer to cast members only through `{{cast:key.field}}`, SHALL use relative dates only, SHALL use mail addresses on the set's `.example` domain only, SHALL write no BSN, and SHALL declare only keys the target schema declares.

#### Scenario: The Zuiddrecht fragment validates statically

@e2e exclude covered by ZuiddrechtFragmentTest::test_the_fragment_validates_clean (python unittest, tests/example-sets/test_validate_example_set.py): runs the validator against the fragment, the merged register schemas and OpenRegister's cast, and expects exit 0 and CLEAN; it needs an OpenRegister checkout (OPENREGISTER_ROOT, or a sibling openregister directory) and skips without one
- **GIVEN** `lib/Settings/example-sets/zuiddrecht.json` and the cast in OpenRegister's `lib/Settings/example-sets/zuiddrecht.json`
- **WHEN** `python3 -I tests/example-sets/validate_example_set.py` runs against the merged register schemas
- **THEN** it SHALL report every object clean and exit 0

#### Scenario: The demo seed stays separate
@e2e exclude no UI flow: the fragment adds a file and changes neither DemoSeedService nor demo_seed_data.json

- **GIVEN** the Zuiddrecht set is installed
- **WHEN** an administrator runs `occ pipelinq:demo:seed` or its removal
- **THEN** the seed SHALL add or remove only its own objects and SHALL leave the set's clients and tickets in place

### Requirement: pipelinq ships its part of the frankendesk example set

pipelinq MUST ship a `frankendesk` fragment whose objects all name a schema of the pipelinq register and quote their
people and organisation from OpenRegister's cast.

#### Scenario: Stadt Freiburg is a client with four contacts

- **GIVEN** OpenRegister ships the `frankendesk` cast
- **WHEN** the set `frankendesk` is installed
- **THEN** pipelinq holds the client Stadt Freiburg with customer number ORG-2026-0087 owned by `ines`
- **AND** four contacts of that client, with Mathilde Lefèvre as main contact
- **AND** four inbound contact moments of that client

### Requirement: The frankendesk example set names the bureau's Pipelinq navigation

The `frankendesk` example set MUST set the app setting `manifest_delta` to a keyed manifest delta that gives the
navigation the words of board frankendesk/Sidebar, and MUST NOT name the municipal contact centre items.

#### Scenario: The bureau sees its own navigation

- **GIVEN** the `frankendesk` example set is installed
- **WHEN** Inês opens Pipelinq
- **THEN** the navigation shows Dashboard, Mijn opvolging and Opvolging team
- **AND** under Relaties: Organisaties, Personen, Contactmomenten
- **AND** under Trajecten: Onboardings and Verlengingen
- **AND** the primary button reads Nieuw contactmoment
- **AND** there is no Vragen en meldingen, Afspraken or Gemeenten entry
@e2e exclude covered by FrankendeskExampleSetTest::testTheBureauCarriesItsOwnNavigation (phpunit): the set's manifest delta labels Mijn opvolging, Opvolging team, Organisaties, Personen, Contactmomenten, Trajecten, Onboardings and Verlengingen, names the primary action Nieuw contactmoment and removes Vragen en meldingen (Tickets), Afspraken and Gemeenten

#### Scenario: Another install keeps its menu

- **GIVEN** an install without the `frankendesk` example set
- **THEN** `manifest_delta` is unset and the navigation is the simple profile as before

### Requirement: The frankendesk example set shapes the organisation page as board PqOrganisation draws it

The `frankendesk` example set's `manifest_delta` MUST patch page `ClientDetail` with the board's breadcrumb, pills,
tabs and card titles, and MUST NOT change the page for an install without the set.

#### Scenario: Inês opens Stadt Freiburg

- **GIVEN** the `frankendesk` example set is installed
- **WHEN** Inês opens Stadt Freiburg from Organisaties
- **THEN** the breadcrumb reads Organisaties and the pills read Gemeente and In onboarding
- **AND** the header shows the organisation id and no KPI tiles
- **AND** the tabs read Overzicht, Contactpersonen, Zaken, Contactmomenten and Documenten
- **AND** the overview shows Kerngegevens, Contactpersonen, Zaken and Contactmomenten
- **AND** there is no KvK side card

#### Scenario: Another install keeps its client page

- **GIVEN** an install without the `frankendesk` example set
- **THEN** `manifest_delta` is unset and the client page is as before

### Requirement: The frankendesk example set gives the organisation its contact moments and notes as board PqOrganisation draws them

The `frankendesk` example set MUST seed six contact moments for Stadt Freiburg, each with a contact person and a
channel the organisation page's feed maps, and two notes on the organisation. Its `manifest_delta` MUST show the newest
four moments with the channel as a pill, and MUST NOT change the page for an install without the set.

#### Scenario: Inês reads the contact moments of Stadt Freiburg

- **GIVEN** the `frankendesk` example set is installed
- **WHEN** Inês opens Stadt Freiburg
- **THEN** the Contactmomenten tab counts 6
- **AND** the overview's Contactmomenten card lists the newest four, with the pills Chat, E-mail, Gesprek and Telefoon
- **AND** the card has a link Alles to the Contactmomenten tab

#### Scenario: Inês reads the notes on Stadt Freiburg

- **GIVEN** the `frankendesk` example set is installed
- **WHEN** Inês opens Stadt Freiburg
- **THEN** the Notities card shows her note of yesterday 16:40 and Sofia Oliveira's note of day -5

#### Scenario: Another install keeps its feed

- **GIVEN** an install without the `frankendesk` example set
- **THEN** the client page's contact moments feed is as before

### Requirement: The La Frankendesk organisation page lists the organisation's cases

The `frankendesk` example set SHALL give client Stadt Freiburg the master entity ref Dossiq's frankendesk set gives the
same organisation, so the organisation page's Zaken card lists its cases.

#### Scenario: Inês opens Stadt Freiburg and reads its cases

- **GIVEN** Dossiq's and Pipelinq's `frankendesk` example sets are installed
- **WHEN** Inês opens the organisation page of Stadt Freiburg
- **THEN** the Zaken card lists 2026-0412, 2026-0401 and 2026-0420

### Requirement: pipelinq ships its part of the conduction example set

pipelinq MUST ship a `conduction` fragment that quotes its people and organisations from OpenRegister's cast and holds the clients, tickets, contact moments, contracts and service levels that boards conduction/LpToday, PqCustomer and Pt* and commonground/PtStart and PtTickets draw. Both client portals read the same clients.

#### Scenario: Zuiddrecht's ticket counts
@e2e exclude no UI flow: the fragment is data; its rows are asserted by ConductionExampleSetTest

- **GIVEN** OpenRegister ships the `conduction` cast
- **WHEN** the set `conduction` is installed
- **THEN** Gemeente Zuiddrecht has 44 tickets, of which T-2026-0871, T-2026-0866 and T-2026-0859 are open and 41 are resolved
- **AND** T-2026-0871 Woo-publicatie blijft hangen op indexeren waits on the client and is handled by `jules`
- **AND** Gemeente Zuiddrecht has 42 contact moments and six contact persons, with Fatima el Idrissi as main contact

#### Scenario: The other portals' open tickets
@e2e exclude no UI flow: the fragment is data; its rows are asserted by ConductionExampleSetTest

- **WHEN** the set `conduction` is installed
- **THEN** Veldhuis Engineering has two open tickets and none waits on the client
- **AND** Gemeente Noorderwaard has four open tickets, of which T-2026-0418 waits on the client

#### Scenario: Contracts and service levels
@e2e exclude no UI flow: the fragment is data; its rows are asserted by ConductionExampleSetTest

- **WHEN** the set `conduction` is installed
- **THEN** contract CON-2024-031 of Gemeente Zuiddrecht is 4.840 euro a month under the SLA policy SLA Plus
- **AND** Veldhuis Engineering's Support light holds eight hours a month for 390 euro
- **AND** every SLA policy of the set pauses while a ticket waits on the client

#### Scenario: Noor's open leads on LpToday
@e2e exclude no UI flow: the fragment is data; its rows are asserted by ConductionExampleSetTest

- **WHEN** the set `conduction` is installed
- **THEN** `noor` has four open leads in the pipeline Uitbreidingen bij klanten: Uitbreiding met Decidiq (Gemeente Zuiddrecht, Offerte, 24.000 euro), Learniq voor 640 medewerkers (Gemeente Delft, Intake, 18.500 euro), Filinq naast OpenCatalogi (Hoeksche Waard, Aanvraag ontvangen, 9.800 euro) and Dossiq naar 120 gebruikers (Veldhuis Engineering, Akkoord en inrichting, 6.400 euro)
- **AND** together they are 58.700 euro open and 24.290 euro weighted by the stage probabilities
- **AND** each lead has an open task for its next step, assigned to `noor`
