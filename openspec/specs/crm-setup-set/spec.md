---
status: done
---

# crm-setup-set Specification

## Purpose
How an organisation brings its CRM into Pipelinq from another tool: a lead and a ticket name the source record they came from (`externalKey`, `externalSystem`), so an import can be repeated without duplicates and a record is found by its old key, and the configuration set `crm-sales-and-service` installs the sales and service pipelines and the ticket categories without demo data. Archived from change `crm-setup-set-and-external-key` (19 Dec 2026).

## Requirements

### Requirement: A lead and a ticket name the record they came from

`lead` and `ticket` SHALL carry the optional properties `externalKey` and `externalSystem`. Together they identify one record in a source tool. Searching a list for an external key SHALL find the record that carries it. A record without them SHALL behave as before.

#### Scenario: A repeated import updates instead of duplicating
@e2e exclude covered by tests/Unit/Service/SearchConsole/SearchConsoleImportServiceTest.php::testARerunUpdatesInsteadOfDuplicating (phpunit)
- **GIVEN** a lead with `externalSystem` "tracker" and `externalKey` "SALES-12"
- **WHEN** an import writes a lead with the same external system and key
- **THEN** the importer finds the existing lead by those two values and updates it, and one lead with that key exists

#### Scenario: A user finds a lead by its old key
- **GIVEN** a lead with `externalKey` "SALES-12"
- **WHEN** a user searches the lead list for "SALES-12"
- **THEN** the lead is in the results

### Requirement: A configuration set installs the sales and service pipelines without demo data

Pipelinq SHALL ship the example set `crm-sales-and-service`: a Sales lead pipeline (Nieuw, Lead, Gekwalificeerd, Prospect, Offerte, closed Gewonnen and Verloren), a Service ticket pipeline (Nieuw, In behandeling, Wacht op klant, Opgelost, Gesloten) and the ticket categories verstoring, klantvraag, implementatie, update, bug and wens. It SHALL hold no records and no organisation or person names.

#### Scenario: An administrator installs the set from the wizard
- **GIVEN** the setup wizard's example-data step
- **WHEN** the administrator loads `crm-sales-and-service`
- **THEN** the two pipelines exist with their stages, and the lead and ticket lists are still empty
- @e2e exclude covered in part by tests/Unit/Settings/CrmSalesAndServiceSetTest.php::testTheSalesPipeline, ::testTheServicePipeline and ::testTheSetHoldsConfigurationOnly (phpunit): the shipped set holds the Sales and Service pipelines with their stages and no lead, ticket, client or contact; the wizard step that loads it is not exercised here

#### Scenario: The set holds configuration only
@e2e exclude covered by tests/Unit/Settings/CrmSalesAndServiceSetTest.php::testTheSetHoldsConfigurationOnly (phpunit)
- **GIVEN** the shipped file `lib/Settings/example-sets/crm-sales-and-service.json`
- **WHEN** a test reads its objects
- **THEN** every object is a pipeline or a category, and none is a lead, ticket, client or contact
