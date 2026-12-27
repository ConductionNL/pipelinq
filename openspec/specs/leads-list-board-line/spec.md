# leads-list-board-line Specification

## Purpose
The leads list as the board draws it, with the weighted forecast that follows the rows in the list.

## Requirements

### Requirement: The leads list is the board

The leads list SHALL open filtered on the default pipeline as a removable filter, SHALL name the open pipeline's value
and the weighted forecast on its count line, SHALL show each lead's client and source under its title, and SHALL count
its Verouderd lens.

#### Scenario: PqLeads
@e2e exclude covered in part by tests/e2e/leads-active-filter-line.spec.ts ("the default pipeline is one named, removable chip and the badge counts it", playwright): the Active line shows the default pipeline as a chip reading "Pijplijn: ...". The count line ("open leads, in de pijplijn, gewogen, winkans eerst") and the row line of "Woonportaal voor huurders" are not asserted by any test yet

- **WHEN** a user opens Leads
- **THEN** the Active line shows "Pijplijn: Verkoop", the count line reads "… open leads · € … in de pijplijn, € …
  gewogen · winkans eerst", and "Woonportaal voor huurders" reads "Woningcorporatie Drechtwonen · via het webformulier"

### Requirement: The weighted forecast follows the list

`GET /api/analytics/commercial` SHALL compute the open pipeline value and the weighted forecast over the leads that match
its `filter[<field>]=<value>` parameters (a list value matches any of its values), and over every lead without one.

#### Scenario: The sales pipeline
@e2e exclude covered by CommercialAnalyticsServiceTest::testOpenPipelineFollowsALeadFilter (phpunit): open leads in sales worth 1000 at 50% and 4000 at 25% and one of 2000 in partners give, with the lead filter pipeline=sales, weightedForecast 1500 and openPipelineValue 5000; AnalyticsControllerTest::testCommercialPassesTheListFilter hands the request's filter map to the service as that lead filter.

- **GIVEN** open leads in the sales pipeline worth 1000 at 50% and 4000 at 25%, and one in another pipeline
- **WHEN** the leads list asks with `filter[pipeline]=sales`
- **THEN** the weighted forecast is 1500 and the open pipeline value 5000
