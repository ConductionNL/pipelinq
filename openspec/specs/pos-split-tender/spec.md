# pos-split-tender Specification

## Purpose
Tender types for the POS and paying one sale with several tenders, including reading the tender types from their own register and schema.

## Requirements

### Requirement: The tender type list reads only tender types

The tender type list MUST read the tender type schema of the configured register, whatever an earlier read or write in the same request left behind.

#### Scenario: another schema was read first
@e2e exclude covered by PosTenderServiceTest::testListTenderTypesReadsOnlyTheTenderTypeSchema (phpunit): with the application schema left as the context by an earlier read, the tender type list answers only the tender type rows (CASH, not the Hello World application) because the query names register and schema inside its filters; dropping the schema filter fails it.


- GIVEN the tender types Contant, Pin, Cadeaubon and Op rekening
- AND an earlier call in the request left the application schema as the context
- WHEN the admin opens the POS tab
- THEN the tender type list shows the four tender types and nothing else
