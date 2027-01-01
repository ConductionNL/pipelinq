## ADDED Requirements

### Requirement: The contract metrics routes read the engine
The routes `GET /api/contracts/metrics/summary` and `GET /api/contracts/metrics/renewal` SHALL answer from the render of the report template `contract-figures` and SHALL compute nothing themselves. A caller without the CRM privilege SHALL be refused before the engine is asked. When the engine cannot render the template the routes SHALL answer 503.

#### Scenario: The summary is the engine's recurring revenue
- **GIVEN** a privileged caller and the template `contract-figures` installed
- **WHEN** the caller asks for the metrics summary
- **THEN** the answer holds the template's `mrr`, `arr`, `activeCount` and `expiringCount`
@e2e exclude covered by ContractControllerTest::testSummaryIsTheEnginesRecurringRevenue and ContractFiguresReaderTest::testSummaryReadsTheRecurringRevenueRow (phpunit): the engine is OpenRegister's and is not run here.

#### Scenario: The renewal figures are rendered over the asked period
- **GIVEN** a privileged caller
- **WHEN** the caller asks for the renewal metrics from 2026-06-01 to 2026-06-30
- **THEN** the template renders over that period and the answer holds `renewed`, `churned`, `renewalRate` and `churnedMrr`
@e2e exclude covered by ContractControllerTest::testRenewalMetricsAreTheEnginesFiguresForThePeriod and ContractFiguresReaderTest::testRenewalsAreRenderedOverTheAskedPeriod (phpunit).

#### Scenario: No engine, no invented figures
- **GIVEN** the template is not installed or the render lacks a section
- **WHEN** a privileged caller asks for the metrics summary
- **THEN** the route answers 503 and no zero figures
@e2e exclude covered by ContractControllerTest::testAnUnavailableEngineAnswers503 and ContractFiguresReaderTest::testARenderWithoutASectionFails (phpunit).

## REMOVED Requirements

### Scenario: Per-client recurring value
Removed from "Recurring revenue roll-up": no route or screen called it, and it is not a figure of the template.
