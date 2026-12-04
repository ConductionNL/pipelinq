# client-management Specification (delta)

## Purpose

Requirements for capability matrix rows whose behaviour no requirement stated yet. Rows: `clients-party-kind`, `clients-opencorporates`, `clients-custom-fields`.

## ADDED Requirements

### Requirement: A client records what kind of party it is

The system SHALL let a user set the kind of a client from the party kinds the administrator keeps, which include at least citizen and business.

#### Scenario: An organisation is marked as a business

- GIVEN the party kinds citizen and business exist
- WHEN a user edits an organisation client and sets its kind to business
- THEN the client page shows the kind business
- AND the client list can be filtered on that kind

### Requirement: An organisation abroad can be looked up in an international company register

The system SHALL let a user search an international company register by name and country and make a new organisation client from the chosen result, as board PqProspects draws it ("Bedrijf in het buitenland opzoeken" under the prospect list).

#### Scenario: A German company becomes an organisation

- GIVEN a user on the Prospects page
- WHEN they search the international register for Aachen in Germany
- THEN each company found shows its name, its registration number and place, and whether the register calls it active
- AND Create organisation makes an organisation client with the registered name, address, place, country and registration number, and opens its page, where the user can change them

#### Scenario: A search the register cannot take is refused

- GIVEN a user on the Prospects page
- WHEN they search without a name, or for a country the search does not cover (the Netherlands is looked up in the KVK)
- THEN the search is refused with the reason and nothing is asked of the register

### Requirement: The client page shows who changed what and when

The client page SHALL show the record's history: every change with the date, the user who made it and the fields it changed. The side column SHALL show the last change and link to the full history.

#### Scenario: A colleague changed the phone number
- GIVEN Jeroen changed the phone number of client Jansen yesterday
- WHEN Sanne opens Jansen's client page and opens History
- THEN the history lists yesterday's change by Jeroen with the old and new phone number
- AND the side column reads that the record was last changed by Jeroen
- @e2e exclude history comes from the OpenRegister audit trail; covered by the manifest page config

### Requirement: A field an administrator adds to the client schema shows on the client pages

The system SHALL show a property that an administrator adds to the client schema in OpenRegister on the client form, the client page and the client list without a code change or a release of pipelinq. Pipelinq SHALL read the client schema at runtime through the register resolver, so the new property arrives with the client record.

#### Scenario: An administrator adds a contract number to clients

@e2e exclude the scenario changes the client schema in OpenRegister during the run; checked on a live instance (task 37.1)

- GIVEN an administrator adds the text property "Contract number" to the client schema in OpenRegister and saves it
- WHEN a user opens New client in pipelinq
- THEN the form offers a "Contract number" field
- AND a value saved there shows on the client page and can be shown as a column in the client list
