# pos-staff-sales-report Specification

## Purpose
The POS staff sales report: per staff member, the number of fiscally final transactions and their sales and tax with refunds subtracted, computed by OpenRegister's report engine from the template pipelinq ships.

## Requirements

### Requirement: The POS staff sales report is a report template on OpenRegister's engine

Pipelinq SHALL ship a report template `pos-staff-sales` in its register configuration. For each staff member it gives the number of fiscally final transactions (confirmed, settled, refunded), the total and the tax, with refunds subtracted. `GET /api/pos/reports/staff-sales` SHALL answer from that template's render. The template SHALL be one grouped section whose calculated columns net the refunds per staff member (SUM with a condition, openregister#21938). Pipelinq SHALL NOT compute these figures in its own code beyond naming the staff member.

#### Scenario: The template gives the same figures
@e2e exclude covered by PosStaffReportGoldenTest::testTemplateGivesTheOldFigures (phpunit): the shipped pos-staff-sales template, rendered over one fixture of transactions, gives per staff member the same count, net sales and net tax as the old PHP reduce of that fixture
- **GIVEN** a fixture of POS transactions and the figures the current POS staff sales report code produces for it
- **WHEN** the template `pos-staff-sales` renders through the engine for the same period and filters
- **THEN** every figure equals the old output, or this change names each deliberate difference

#### Scenario: The screen and the route read the engine
- **GIVEN** the POS staff sales report in pipelinq
- **WHEN** a user opens it, or a caller asks for its figures or an export
- **THEN** the figures come from the engine (its json output, or its csv, xlsx, ods, html and pdf writers), exports and schedules are the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone
@e2e exclude covered by PosStaffReportEngineOnlyTest::testTheReportComesFromTheRenderAndReadsNoTransactions (phpunit) and PosStaffReportControllerTest::testStaffSalesReturnsReportRowsForManager (phpunit): PosStaffReportService asks OpenRegister only for the template and returns exactly the figures the engine rendered, and the route answers with the service's rows; the gate-119 count is checked by that gate, not by this test
- **GIVEN** pipelinq main after this change
- **WHEN** the tree is searched for the aggregation code of `PosStaffReportService`
- **THEN** it no longer exists, the route answers from the engine render, and gate-119's count for the app is not higher
