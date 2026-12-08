# client-management Delta: custom-client-fields-admin

**Scope**: an administrator adds, edits and deletes the client fields of the organisation on the admin page (board PqAdmin, Algemeen > Eigen klantvelden), and they land in the client schema in OpenRegister.

## ADDED Requirements

### Requirement: An admin manages the custom client fields (REQ-CCF-001)

The admin page MUST offer an "Eigen klantvelden" section after Relatietypen listing each custom client field with its label, its type and its details in words. An administrator MUST be able to add a field with a label and a type (text, choice, date or number), a maximum length for text and the options of a choice. Saving MUST write the field as a property of the client schema in OpenRegister, with the label as its title, before the field list is stored, so a refused schema save stores nothing. A choice MUST be facetable. A field's key MUST be made from its label and MUST NOT be a property the client schema already carries for something else. Editing a field MUST keep its key, so stored values stay. A re-import of the register MUST keep the fields. Only an administrator may read or change the list.

#### Scenario: Admin adds a text field

- **GIVEN** an administrator on Algemeen > Eigen klantvelden
- **WHEN** they add "Contractnummer" as Tekst with at most 50 characters
- **THEN** the client schema in OpenRegister carries `contractnummer` with title "Contractnummer", type string and maxLength 50
- **AND** the table lists "Contractnummer", "Text", "At most 50 characters"
- **AND** the field shows on the client form and the client detail page

#### Scenario: Admin adds a choice

- **WHEN** an administrator adds "Accountniveau" as Keuzelijst with options "Brons, Zilver, Goud, Platina"
- **THEN** the client schema carries `accountniveau` with that enum and facetable true
- **AND** the table lists the options and says the field can be filtered and sorted in the client list

#### Scenario: A key the schema already uses is refused

- **WHEN** an administrator adds a field labelled "Email"
- **THEN** the save is refused with "The client schema already has a field with this name." and the schema is unchanged

#### Scenario: A re-import keeps the fields

- **GIVEN** a stored field "Contractnummer"
- **WHEN** the register is imported again after an update
- **THEN** the client schema still carries `contractnummer`
- @e2e exclude a re-import needs an app upgrade on the instance; covered by PHPUnit on `ConfigFileLoaderService` (testTheStoredClientFieldsSurviveAnImport)

### Requirement: Deleting a custom client field names its cost (REQ-CCF-002)

Deleting a custom client field MUST first say how many clients have a value in it and that the values are lost. On confirmation the property MUST be removed from the client schema, the field from the stored list, and a background job running as the administrator MUST empty the field on every client that had it.

#### Scenario: Delete a field with values

- **GIVEN** a custom field "Oud ID" with a value on 30 clients
- **WHEN** the administrator presses Verwijderen
- **THEN** the page asks 'Delete field "Oud ID"? 30 clients have a value here; it will be lost.'
- **AND** on confirmation the client schema no longer carries `oudId`, and a job empties `oudId` on those 30 clients
