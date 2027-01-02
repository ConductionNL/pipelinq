## ADDED Requirements

### Requirement: The sync group may write, assign and note leads and tickets

The shipped register SHALL grant the group `integriq-sync` `create`, `read`, `update`, `assign`
and `noteAs` on the lead and ticket schemas, and SHALL grant it nothing else on those schemas and
nothing on any other schema. `assign` and `noteAs` on lead and ticket SHALL name only
`integriq-sync`. Every grant lead and ticket carried before SHALL stay.

#### Scenario: The sync group holds what the CRM sync needs
- **GIVEN** the shipped register merged as the import does
- **WHEN** the lead and ticket blocks are read
- **THEN** each grants `integriq-sync` `create`, `read`, `update`, `assign` and `noteAs`
- @e2e exclude register configuration without UI of its own; covered by PHPUnit (SyncIdentityRightsTest)

#### Scenario: The sync group holds nothing more
- **GIVEN** the shipped register
- **THEN** `integriq-sync` holds no `delete` or `export` on lead or ticket and appears on no other schema
- @e2e exclude register configuration without UI of its own; covered by PHPUnit (SyncIdentityRightsTest)

#### Scenario: Everyone else keeps what they had
- **GIVEN** the shipped register
- **THEN** the staff, `user:pipelinq-system`, `pipelinq-messaging-service`, the web form's `public` create and the collaborator rule keep their grants, and `assign` and `noteAs` name nobody but `integriq-sync`
- @e2e exclude register configuration without UI of its own; covered by PHPUnit (SyncIdentityRightsTest, RegisterAccessDeclaredTest)

#### Scenario: The CRM group sync never grants assign or noteAs
- **GIVEN** a configured CRM group
- **WHEN** `RegisterAccessSync` rewrites the lead and ticket blocks
- **THEN** the CRM group is added to `update`, and `assign` and `noteAs` still name only `integriq-sync`
- @e2e exclude background sync without UI of its own; covered by PHPUnit (SyncIdentityRightsTest)
