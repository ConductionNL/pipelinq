## ADDED Requirements

### Requirement: The wizard offers the example sets the app ships

The setup status SHALL list every OpenRegister example set the app ships in
`lib/Settings/example-sets` as a dataset choice, after "None" and the app's own
seed. Loading one SHALL install it through OpenRegister's example-set
service (`ExampleSetAdminServiceInterface`, the code path of its admin HTTP path
and its occ command), one install at a time. The pick SHALL be recorded only after the set
loaded. A refused set SHALL write nothing and the response SHALL say why.
Passwords of accounts the set made SHALL be returned once and stored nowhere.
A fresh install SHALL load nothing.

#### Scenario: An admin loads the kvk example set

- **GIVEN** OpenRegister with example-set support is installed
- **WHEN** the admin clicks Load on the card "Example set: Kvk"
- **THEN** the set is installed through OpenRegister
- **AND** the step reports done with `kvk` as the dataset

#### Scenario: A set with an invalid value

- **GIVEN** a set OpenRegister refuses
- **WHEN** the admin loads it
- **THEN** nothing is written, the pick is not recorded and the message names the refusal
