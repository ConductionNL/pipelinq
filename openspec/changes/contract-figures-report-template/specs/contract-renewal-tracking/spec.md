## ADDED Requirements

### Requirement: The contract figures are an engine template
The recurring revenue summary (MRR, ARR, the number of active and expiring contracts) and the renewal figures of a period (renewed, churned, renewal rate and churned MRR over the contracts whose end date falls in the period) SHALL be the report template `contract-figures`, shipped in pipelinq's register configuration and owned by pipelinq, rendered by OpenRegister's report engine for a period. Every figure SHALL equal what `RecurringRevenueService` computes for the same contracts and period, except ARR, which the template annualises from the unrounded monthly figure.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of contracts and the figures the current contract figures code produces for it
- **WHEN** the template `contract-figures` renders through the engine for the same period and filters
- **THEN** every figure equals the old output, or the OpenSpec change names each deliberate difference
@e2e exclude covered by ContractFiguresParityTest::testTheTemplateGivesTheOldFigures, ::testAnEmptyPeriodGivesZeroRenewals and ::testArrIsAnnualisedFromTheUnroundedMonthlyFigure (phpunit): the shipped template, read by a fake engine, gives the old code's MRR, ARR, status counts and renewal figures on one fixture, and the one named difference (ARR from the unrounded MRR) is pinned; the engine itself is OpenRegister's and is not run here.

#### Scenario: The template is pipelinq's own
- **GIVEN** pipelinq's register configuration
- **WHEN** it is imported
- **THEN** it carries the report template `contract-figures` with `app` pipelinq over the `salesContract` schema
@e2e exclude covered by ContractFiguresParityTest::testTheTemplateIsPipelinqsOwn (phpunit): the shipped object is a report template of app pipelinq over pipelinq's salesContract schema.
