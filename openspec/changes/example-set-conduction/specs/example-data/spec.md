## ADDED Requirements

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
